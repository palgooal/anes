<?php

namespace App\Notifications\Channels;

use App\Models\User;
use App\Notifications\BookingCodeNotification;
use App\Notifications\BookingConfirmationNotification;
use App\Notifications\WhatsAppCodeNotification;
use App\Services\Booking\DemoCodeFile;
use App\Services\WhatsApp\MessageLogger;
use App\Services\WhatsApp\WhatsAppConfig;
use App\Services\WhatsApp\WhatsAppSettings;
use App\Services\WhatsApp\WhatsAppTokenMonitor;
use App\Services\WhatsApp\WhatsAppUnavailableException;
use App\WhatsAppMessagePurpose;
use App\WhatsAppSendStatus;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use SensitiveParameter;
use Throwable;

/**
 * Sends authentication codes and booking confirmations through the WhatsApp Business (Meta Cloud) API.
 *
 * The "log" driver writes the message to the application log instead, so the
 * login screens work locally before the number is connected in Meta.
 *
 * Which settings apply is decided by WhatsAppSettings (database or .env), except
 * for an administrator's test, which carries the settings of the environment the
 * administrator chose (REQ-WA-12).
 * Every attempt that reaches Meta, or is blocked, is recorded by MessageLogger;
 * the "log" driver sends nothing and records nothing.
 */
class WhatsAppChannel
{
    public function __construct(private WhatsAppSettings $settings, private MessageLogger $logger, private WhatsAppTokenMonitor $tokens, private DemoCodeFile $demoCode) {}

    /**
     * @throws RequestException when Meta rejects the message.
     * @throws WhatsAppUnavailableException when sending is disabled or the settings are incomplete.
     */
    public function send(object $notifiable, WhatsAppCodeNotification|BookingConfirmationNotification $notification): void
    {
        $to = $notifiable->routeNotificationFor('whatsapp', $notification);

        if (! $to) {
            return;
        }

        $confirmation = $notification instanceof BookingConfirmationNotification;
        $config = $confirmation
            ? $this->settings->current()->withTemplate((string) config('anis_booking.confirmation_template'), (string) config('anis_booking.confirmation_template_language'))
            : ($notification->config() ?? $this->settings->current());

        $log = fn (WhatsAppSendStatus $status, ?Response $response = null, ?Throwable $exception = null, ?int $durationMs = null) => $this->logger->record(
            config: $config,
            purpose: $notification->purpose,
            recipient: (string) $to,
            status: $status,
            userId: $notifiable instanceof User ? $notifiable->getKey() : null,
            oneTimeCodeId: $confirmation ? null : $notification->oneTimeCodeId,
            response: $response,
            exception: $exception,
            durationMs: $durationMs,
            bookingId: $confirmation || $notification instanceof BookingCodeNotification ? $notification->bookingId : null,
            bookingOtpGeneration: $notification instanceof BookingCodeNotification ? $notification->generation : null,
        );

        if ($config->isBlocked()) {
            $log(WhatsAppSendStatus::Blocked);

            throw WhatsAppUnavailableException::for($config);
        }

        if ($config->writesToLog()) {
            if ($confirmation) {
                Log::info('WhatsApp booking confirmation (log driver, not sent)');

                return;
            }
            if ($notification->purpose === WhatsAppMessagePurpose::Booking) {
                if ($notification instanceof BookingCodeNotification && $this->demoCode->accepts((string) $to)) {
                    $this->demoCode->write($notification);
                }
                Log::info('WhatsApp booking code (log driver, not sent)');

                return;
            }
            // The plain code is only written to the log locally and in tests (REQ-WA-34),
            // and an administrator's test code never is (AC-WA-22).
            $showCode = app()->environment('local', 'testing') && $notification->purpose !== WhatsAppMessagePurpose::AdminTest;

            Log::info('WhatsApp login code (log driver, not sent)', [
                'to' => $to,
                'code' => $showCode ? $notification->code : '****',
            ]);

            return;
        }

        $startedAt = hrtime(true);
        $attemptedAt = WhatsAppTokenMonitor::startedAt();

        try {
            $response = $this->post($config, (string) $to, $this->components($notification));
        } catch (Throwable $exception) {
            // Timeout, lost connection or any unexpected error: the outcome is uncertain.
            $log(WhatsAppSendStatus::fromException($exception), exception: $exception, durationMs: $this->elapsedMs($startedAt));

            throw $exception;
        }

        if (($confirmation || $notification->purpose === WhatsAppMessagePurpose::Booking) && $response->successful()
            && (! is_string($response->json('messages.0.id')) || $response->json('messages.0.id') === '')) {
            $log(WhatsAppSendStatus::Uncertain, response: $response, durationMs: $this->elapsedMs($startedAt));

            throw new \RuntimeException('Booking message acceptance could not be established.');
        }

        // A 2xx answer only means Meta accepted the request, not that the message was delivered.
        $log(
            $response->failed() ? WhatsAppSendStatus::fromFailedResponse($response) : WhatsAppSendStatus::Accepted,
            response: $response,
            durationMs: $this->elapsedMs($startedAt),
        );

        if ($response->failed()) {
            $this->recordRejection($config, $response, $attemptedAt);
        }

        $response->throw();
    }

    /**
     * A saved token refused with OAuth error 190 is marked invalid at once (REQ-WA-22,
     * PH-WA-7). This never changes the result of the send, never sends again and never
     * makes another request: a failure here is only logged by its class and code.
     */
    private function recordRejection(WhatsAppConfig $config, Response $response, CarbonImmutable $attemptedAt): void
    {
        try {
            $this->tokens->recordRejection($config, $response, $attemptedAt);
        } catch (Throwable $exception) {
            try {
                Log::warning('WhatsApp: the token state could not be updated after a rejection.', [
                    'exception' => $exception::class,
                    'code' => (string) $exception->getCode(),
                ]);
            } catch (Throwable) {
                //
            }
        }
    }

    /**
     * Authentication template with a "copy code" button: Meta requires the code both
     * in the body and as the button parameter. A confirmation has body text only.
     *
     * @return list<array<string, mixed>>
     */
    private function components(#[SensitiveParameter] WhatsAppCodeNotification|BookingConfirmationNotification $notification): array
    {
        $text = fn (#[SensitiveParameter] string $value) => ['type' => 'text', 'text' => $value];

        if ($notification instanceof BookingConfirmationNotification) {
            return [['type' => 'body', 'parameters' => array_map($text, [
                $notification->reference, $notification->service, $notification->method, $notification->localStart,
            ])]];
        }

        return [
            ['type' => 'body', 'parameters' => [$text($notification->code)]],
            ['type' => 'button', 'sub_type' => 'url', 'index' => '0', 'parameters' => [$text($notification->code)]],
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $components
     */
    private function post(WhatsAppConfig $config, #[SensitiveParameter] string $to, #[SensitiveParameter] array $components): Response
    {
        return Http::baseUrl("https://graph.facebook.com/{$config->apiVersion}")
            ->withToken((string) $config->accessToken())
            ->connectTimeout(3)
            ->timeout(10)
            ->post("{$config->phoneNumberId}/messages", [
                'messaging_product' => 'whatsapp',
                'to' => $to,
                'type' => 'template',
                'template' => [
                    'name' => $config->templateName,
                    'language' => ['code' => $config->templateLanguage],
                    'components' => $components,
                ],
            ]);
    }

    private function elapsedMs(int $startedAt): int
    {
        return (int) round((hrtime(true) - $startedAt) / 1_000_000);
    }
}
