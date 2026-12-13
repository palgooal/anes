<?php

namespace App\Http\Controllers\Auth\Concerns;

use App\CodeChannel;
use App\CodePurpose;
use App\Models\OneTimeCode;
use App\Models\User;
use App\Notifications\LoginCodeNotification;
use App\Notifications\TwoFactorCodeMail;
use App\SecurityEventType;
use App\Services\Auth\OtpLimiter;
use App\Services\Auth\OtpReservation;
use App\Services\Auth\SecurityLog;
use App\Services\Auth\TrustedDevices;
use App\Services\WhatsApp\WhatsAppUnavailableException;
use App\WhatsAppMessagePurpose;
use App\WhatsAppSendStatus;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\View\View;
use SensitiveParameter;
use Throwable;

/**
 * Shared steps of the code flows: who is waiting for a code (kept in the session
 * between the two screens), the issue limits and the lock (OtpLimiter), sending the
 * code, checking it, and signing in.
 *
 * Beneficiary login codes always go to WhatsApp. The staff two-factor code goes to
 * WhatsApp when it really reaches Meta, otherwise by email (DEC-AUTH-009). That
 * channel is chosen once, before the code is issued, kept in the session, and used
 * again for every resend; it never changes during a pending code screen.
 */
trait HandlesOneTimeCodes
{
    private const PENDING_KEY = 'auth.pending';

    private const SEND_FAILED = 'تعذّر إرسال الرمز على واتساب الآن. حاول بعد قليل، وإن تكرر ذلك تواصل معنا.';

    private const MAIL_SEND_FAILED = 'تعذّر إرسال الرمز إلى بريدك الإلكتروني الآن. حاول بعد قليل، وإن تكرر ذلك تواصل مع الإدارة.';

    private const NO_CHANNEL = 'تعذّر إرسال رمز التحقق الآن: لا تتوفر قناة إرسال. تواصل مع الإدارة.';

    private const CHANNEL_UNAVAILABLE = 'قناة إرسال الرمز غير متاحة الآن. حاول بعد قليل، أو سجّل الدخول من جديد.';

    private const SESSION_RESTART = 'انتهت جلسة التحقق. سجّل الدخول من جديد.';

    private const TOO_SOON = 'انتظر دقيقة قبل طلب رمز جديد.';

    private const DAILY_LIMIT = 'تعذّر إرسال رمز جديد الآن. حاول لاحقاً.';

    private const CODE_DEAD = 'انتهت صلاحية الرمز. اطلب رمزاً جديداً.';

    /**
     * Issue and send a code. Returns false (and reports the error) when it could not be sent.
     *
     * Fail-safe (REQ-WA-27, REQ-WA-28): unless Meta accepted the request, the code is
     * invalidated at once, even if the message might still arrive later. Unexpected
     * errors invalidate the code too, then keep propagating as before. $toPhone sends a
     * beneficiary's code to an approved new number instead of the stored one.
     */
    protected function sendCode(User $user, CodePurpose $purpose, CodeChannel $channel = CodeChannel::WhatsApp, ?string $toPhone = null): bool
    {
        if ($channel === CodeChannel::Mail) {
            return $this->sendCodeByMail($user, $purpose);
        }

        [$oneTimeCode, $plain] = OneTimeCode::issue($user, $purpose);
        $notification = new LoginCodeNotification($plain, $oneTimeCode->id, WhatsAppMessagePurpose::fromCodePurpose($purpose));

        try {
            $toPhone === null
                ? $user->notify($notification)
                : Notification::route('whatsapp', $toPhone)->notify($notification);
        } catch (Throwable $exception) {
            $oneTimeCode->invalidate(WhatsAppSendStatus::fromException($exception));

            if (! $exception instanceof RequestException
                && ! $exception instanceof ConnectionException
                && ! $exception instanceof WhatsAppUnavailableException) {
                throw $exception;
            }

            $this->reportSendFailure($exception);

            return false;
        }

        return true;
    }

    /**
     * Issue the code and send it by email (DEC-AUTH-009). Any failure invalidates the
     * code at once and is logged as a fixed message with the exception class only:
     * never the code, the address, the message body or what the mail server answered.
     */
    private function sendCodeByMail(User $user, CodePurpose $purpose): bool
    {
        [$oneTimeCode, $plain] = OneTimeCode::issue($user, $purpose);

        try {
            $user->notify(new TwoFactorCodeMail($plain));
        } catch (Throwable $exception) {
            $oneTimeCode->invalidateBecause(OneTimeCode::MAIL_FAILED);
            Log::warning('Two-factor code: the email could not be sent.', ['error' => $exception::class]);

            return false;
        }

        return true;
    }

    private function sendFailedMessage(CodeChannel $channel): string
    {
        return $channel === CodeChannel::Mail ? self::MAIL_SEND_FAILED : self::SEND_FAILED;
    }

    /**
     * The channel kept for the pending staff two-factor code. Null when the session
     * predates DEC-AUTH-009 and holds none: such a session is never sent a code again
     * (the user signs in once more), so no channel is ever picked silently.
     */
    protected function pendingChannel(Request $request): ?CodeChannel
    {
        $pending = $request->session()->get(self::PENDING_KEY);

        return is_array($pending) ? CodeChannel::tryFrom((string) ($pending['channel'] ?? '')) : null;
    }

    /**
     * Log a failed send without anything Meta answered and without the request URL:
     * a fixed message with the HTTP status and Meta's numeric error code only. The
     * raw exception message carries up to 120 characters of the answer, and a
     * connection error carries the URL with the Phone Number ID.
     */
    private function reportSendFailure(Throwable $exception): void
    {
        if ($exception instanceof WhatsAppUnavailableException) {
            // Source, mode, environment, template and blocked reason only: no value is secret.
            report($exception);

            return;
        }

        $code = $exception instanceof RequestException ? $exception->response->json('error.code') : null;

        Log::warning('WhatsApp: the code could not be sent.', $exception instanceof RequestException
            ? ['http_status' => $exception->response->status(), 'meta_code' => is_numeric($code) ? (int) $code : null]
            : ['error' => 'connection_error']);
    }

    /**
     * The pending code screen of this purpose, if any.
     *
     * @return array<string, mixed>|null
     */
    protected function pending(Request $request, CodePurpose $purpose): ?array
    {
        $pending = $request->session()->get(self::PENDING_KEY);

        return is_array($pending) && ($pending['purpose'] ?? null) === $purpose->value ? $pending : null;
    }

    /**
     * The user waiting for a code of this purpose, if any.
     */
    protected function pendingUser(Request $request, CodePurpose $purpose): ?User
    {
        $userId = $this->pending($request, $purpose)['user_id'] ?? null;

        return $userId === null ? null : User::find($userId);
    }

    protected function limiter(): OtpLimiter
    {
        return app(OtpLimiter::class);
    }

    protected function securityLog(): SecurityLog
    {
        return app(SecurityLog::class);
    }

    /**
     * Reserve one code issue, and log a refusal. Returns null when the code may be issued,
     * otherwise the refusal.
     */
    protected function reserveIssue(string $subject, CodePurpose $purpose, ?User $user, #[SensitiveParameter] ?string $phone): ?OtpReservation
    {
        $reservation = $this->limiter()->reserve($subject);

        if ($reservation->allowed) {
            $this->securityLog()->record(SecurityEventType::CodeIssued, $user, $phone, ['purpose' => $purpose->value], subject: $phone === null ? $subject : null);

            return null;
        }

        $this->securityLog()->record(SecurityEventType::CodeRefused, $user, $phone, ['purpose' => $purpose->value, 'reason' => $reservation->refusal], subject: $phone === null ? $subject : null);

        return $reservation;
    }

    /**
     * The answer to a refused issue: the lock screen, or a neutral message that says
     * nothing about the account (REQ-AUTH-27, PND-AUTH-02).
     */
    protected function refusedIssue(OtpReservation $reservation, string $retryRoute, string $variant, string $errorKey, ?string $redirectTo = null): RedirectResponse|View
    {
        if ($reservation->refusal === OtpReservation::LOCKED) {
            return $this->lockedView($reservation->seconds, $retryRoute, $variant);
        }

        // A resend within the minute just shows the code screen again, with its countdown.
        if ($reservation->refusal === OtpReservation::TOO_SOON && $redirectTo !== null) {
            return redirect()->route($redirectTo);
        }

        $message = $reservation->refusal === OtpReservation::TOO_SOON ? self::TOO_SOON : self::DAILY_LIMIT;

        return ($redirectTo === null ? back()->withInput(request()->except('password')) : redirect()->route($redirectTo))
            ->withErrors([$errorKey => $message]);
    }

    /**
     * Seconds the staff password check is still locked for, after five wrong passwords
     * (0 = not locked).
     */
    protected function passwordLockedSeconds(string $throttleKey): int
    {
        return RateLimiter::tooManyAttempts($throttleKey, (int) config('auth.one_time_codes.max_attempts'))
            ? RateLimiter::availableIn($throttleKey)
            : 0;
    }

    protected function lockedView(int $seconds, string $retryRoute, string $variant): View
    {
        return view('auth.locked', [
            'seconds' => $seconds,
            'retryRoute' => $retryRoute,
            'variant' => $variant,
        ]);
    }

    /**
     * Check a submitted code against the user's latest code. Returns null on success,
     * otherwise the response to send back. Five wrong tries kill the code; a killed code
     * is a strike towards the escalating lock (PND-AUTH-01).
     */
    protected function checkCode(User $user, CodePurpose $purpose, string $subject, #[SensitiveParameter] string $code, string $retryRoute, string $variant, #[SensitiveParameter] ?string $phone = null): RedirectResponse|View|null
    {
        if ($seconds = $this->limiter()->lockedSeconds($subject)) {
            return $this->lockedView($seconds, $retryRoute, $variant);
        }

        $oneTimeCode = OneTimeCode::latestFor($user, $purpose);

        if ($oneTimeCode && $oneTimeCode->matches($code)) {
            // Using the code is one conditional write (PH-WA-8.5): it is refused when the
            // code was invalidated, used or expired since it was read.
            if ($oneTimeCode->consumeIfUsable()) {
                $this->limiter()->succeeded($subject);

                return null;
            }

            $oneTimeCode = null;
        }

        if ($oneTimeCode === null || $oneTimeCode->isExpired()) {
            $this->limiter()->wrongAttempt($subject);

            return back()->withErrors(['code' => self::CODE_DEAD]);
        }

        $failure = $oneTimeCode->registerFailure();

        return $this->wrongCodeAnswer($failure['left'], $failure['killed'], $failure['usable'], $subject, $purpose, $user, $phone, $retryRoute, $variant);
    }

    /**
     * The answer to a wrong code, the same for a real code and for the screen of a number
     * that receives none (REQ-AUTH-24).
     */
    protected function wrongCodeAnswer(int $left, bool $killed, bool $usable, string $subject, CodePurpose $purpose, ?User $user, #[SensitiveParameter] ?string $phone, string $retryRoute, string $variant): RedirectResponse|View
    {
        $this->limiter()->wrongAttempt($subject);

        if ($killed) {
            $this->securityLog()->record(SecurityEventType::CodeKilled, $user, $phone, ['purpose' => $purpose->value], subject: $phone === null ? $subject : null);

            if ($seconds = $this->limiter()->strike($subject)) {
                $this->securityLog()->record(SecurityEventType::CodeLocked, $user, $phone, ['purpose' => $purpose->value], subject: $phone === null ? $subject : null);

                return $this->lockedView($seconds, $retryRoute, $variant);
            }
        }

        if (! $usable) {
            return back()->withErrors(['code' => self::CODE_DEAD]);
        }

        return back()->withErrors(['code' => 'الرمز غير صحيح. بقي لك '.self::arabicCount($left).'.']);
    }

    /**
     * Sign the user in and send them to their own page. Never a "remember me" cookie
     * (GAP-AUTH-06 and 07): a staff device may be trusted instead (TrustedDevices).
     */
    protected function completeLogin(Request $request, User $user, bool $trustDevice = false): RedirectResponse
    {
        Auth::login($user);
        $request->session()->forget(self::PENDING_KEY);
        $request->session()->regenerate();

        if ($user->role->isBeneficiary()) {
            $this->securityLog()->record(SecurityEventType::BeneficiarySignedIn, $user);
        } else {
            $this->securityLog()->record(SecurityEventType::StaffSignedIn, $user, context: ['channel' => $trustDevice === true ? 'code_trust' : 'code']);

            if ($trustDevice) {
                app(TrustedDevices::class)->grant($user);
                $this->securityLog()->record(SecurityEventType::TrustGranted, $user);
            }
        }

        return redirect()->intended(route($user->role->isBeneficiary() ? 'portal' : 'staff.dashboard'));
    }

    /**
     * "h•••@example.com": the first character of the name and the domain only.
     */
    protected static function maskEmail(string $email): string
    {
        $at = strrpos($email, '@');

        if ($at === false || $at === 0) {
            return '•••';
        }

        return mb_substr($email, 0, 1).'•••'.substr($email, $at);
    }

    /**
     * "محاولة واحدة" / "محاولتان" / "٣ محاولات".
     */
    protected static function arabicCount(int $count): string
    {
        $digits = strtr((string) $count, ['0' => '٠', '1' => '١', '2' => '٢', '3' => '٣', '4' => '٤', '5' => '٥', '6' => '٦', '7' => '٧', '8' => '٨', '9' => '٩']);

        return match (true) {
            $count === 1 => 'محاولة واحدة',
            $count === 2 => 'محاولتان',
            $count <= 10 => "{$digits} محاولات",
            default => "{$digits} محاولة",
        };
    }
}
