<?php

namespace Tests\Feature\Booking;

use App\Models\Booking;
use App\Models\OneTimeCode;
use App\Models\Service;
use App\Models\ServiceProvider;
use App\Models\User;
use App\Models\WhatsAppMessageLog;
use App\Models\WhatsAppSetting;
use App\Notifications\BookingCodeNotification;
use App\Services\Availability\AvailabilityImpact;
use App\Services\Availability\AvailabilityService;
use App\Services\Booking\BookingRefused;
use App\Services\Booking\BookingService;
use App\Services\WhatsApp\WhatsAppWebhook;
use App\WhatsAppEnvironment;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class BookingServiceTest extends TestCase
{
    use DatabaseMigrations;

    private const JOURNEY = 'a-secure-random-session-token-with-32-bytes';

    private const PHONE = '966551234567';

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-12-01 06:00:00', 'UTC'));
        Http::preventStrayRequests();
    }

    private function open(): void
    {
        // Only this isolated test replaces E1's deliberately closed impact binding.
        $this->app->instance(AvailabilityImpact::class, new class implements AvailabilityImpact
        {
            public function isProvisional(): bool
            {
                return false;
            }

            public function affectedBookings(?int $providerId): array
            {
                return [];
            }
        });
        config(['anis_booking.live_approved' => true, 'anis_booking.mode' => 'demo', 'anis_booking.demo_phones' => [self::PHONE, '966551234568']]);
    }

    private function setupService(int $duration = 60): array
    {
        $service = Service::factory()->active()->create(['duration_minutes' => $duration]);
        $provider = ServiceProvider::factory()->create();
        $service->providers()->attach($provider);
        app(AvailabilityService::class)->createRule(User::factory()->admin()->create(), $provider, [
            'weekday' => 0, 'start_time' => '09:00', 'end_time' => '16:00',
            'delivery_method' => 'remote', 'effective_from' => '2026-12-06',
        ]);

        return [$service, $provider];
    }

    private function data(array $extra = []): array
    {
        return $extra + ['name' => 'اسم تجريبي', 'email' => 'person@example.test', 'phone' => self::PHONE,
            'city' => 'الرياض', 'hospital' => 'مستشفى تجريبي', 'age' => 40, 'gender' => 'female'];
    }

    private function hold(Service $service, string $time = '07:00', array $data = [], string $journey = self::JOURNEY): Booking
    {
        return app(BookingService::class)->hold($service->id, CarbonImmutable::parse('2026-12-06 '.$time, 'UTC'), $this->data($data), $journey);
    }

    private function refuses(string $reason, Closure $action): void
    {
        try {
            $action();
        } catch (BookingRefused $e) {
            $this->assertSame($reason, $e->reason);

            return;
        }
        $this->fail('Expected booking refusal: '.$reason);
    }

    public function test_gate_stays_closed_with_provisional_impact_even_when_mode_is_live(): void
    {
        [$service] = $this->setupService();
        config(['anis_booking.mode' => 'live']);
        $this->refuses('closed', fn () => $this->hold($service));
        $this->assertDatabaseCount('bookings', 0);
        Http::assertNothingSent();
    }

    public function test_off_and_unlisted_demo_numbers_cannot_reserve_or_send(): void
    {
        [$service] = $this->setupService();
        $this->open();
        config(['anis_booking.mode' => 'off']);
        $this->refuses('closed', fn () => $this->hold($service));
        config(['anis_booking.live_approved' => true, 'anis_booking.mode' => 'demo', 'anis_booking.demo_phones' => []]);
        $this->refuses('closed', fn () => $this->hold($service));
        $this->assertDatabaseCount('bookings', 0);
        Http::assertNothingSent();
    }

    public function test_hold_reserves_capacity_and_repeat_does_not_extend_expiry(): void
    {
        [$service, $provider] = $this->setupService();
        $this->open();
        $hold = $this->hold($service);
        $this->travel(1)->minutes();
        $repeat = $this->hold($service);

        $this->assertSame($hold->id, $repeat->id);
        $this->assertSame($provider->id, $hold->reserved_provider_id);
        $this->assertSame('2026-12-01 06:05:00', $repeat->hold_expires_at->toDateTimeString());
        $this->assertTrue($hold->is_demo);
        $this->assertSame(hash('sha256', self::JOURNEY), $hold->journey_token);
        $this->assertDatabaseCount('bookings', 1);
        $this->assertDatabaseCount('booking_events', 1);
    }

    public function test_partial_overlap_buffer_and_cross_service_occupancy(): void
    {
        [$service, $provider] = $this->setupService();
        $other = Service::factory()->active()->create(['duration_minutes' => 30]);
        $other->providers()->attach($provider);
        $this->open();
        $this->hold($service); // Riyadh 10:00-11:00, occupied until 11:10.
        $slots = app(BookingService::class)->availableSlots($other->id, '2026-12-06', '2026-12-06');
        $times = array_column($slots, 'local_start');

        foreach (['09:30', '10:00', '10:30', '11:00'] as $time) {
            $this->assertNotContains('2026-12-06 '.$time, $times);
        }
        $this->assertContains('2026-12-06 11:30', $times);
        $this->assertSame(['starts_at', 'ends_at', 'local_start'], array_keys($slots[0]));
        $this->refuses('slot', fn () => $this->hold($other, '07:30', ['phone' => '966551234568']));
    }

    public function test_expiry_releases_capacity_without_job_and_is_recorded_on_touch(): void
    {
        [$service] = $this->setupService();
        $this->open();
        $hold = $this->hold($service);
        $this->travel(5)->minutes();
        $slots = app(BookingService::class)->availableSlots($service->id, '2026-12-06', '2026-12-06');
        $this->assertContains('2026-12-06 10:00', array_column($slots, 'local_start'));
        $this->refuses('journey', fn () => app(BookingService::class)->verifyCode($hold->id, self::PHONE, self::JOURNEY, '123456'));
        $this->assertSame('expired', $hold->fresh()->status);
        $this->hold($service, data: ['phone' => '966551234568']);
        $this->assertDatabaseCount('bookings', 2);
    }

    public function test_other_journey_is_refused_without_disclosing_or_mutating_hold(): void
    {
        [$service] = $this->setupService();
        $this->open();
        $hold = $this->hold($service);
        $snapshot = $hold->fresh()->getAttributes();
        $this->refuses('journey', fn () => $this->hold($service, '09:00', journey: str_repeat('x', 40)));
        $this->refuses('journey', fn () => app(BookingService::class)->sendCode($hold->id, self::PHONE, str_repeat('x', 40)));
        $this->assertSame($snapshot, $hold->fresh()->getAttributes());
    }

    public function test_failed_swap_keeps_old_hold_and_success_releases_old_slot(): void
    {
        [$service] = $this->setupService();
        $this->open();
        $hold = $this->hold($service);
        $this->hold($service, '09:00', ['phone' => '966551234568']);
        $this->refuses('slot', fn () => $this->hold($service, '09:00'));
        $this->assertSame('07:00', $hold->fresh()->starts_at->format('H:i'));
        $swapped = $this->hold($service, '10:30');
        $this->assertSame($hold->id, $swapped->id);
        $this->assertSame($hold->hold_expires_at->toDateTimeString(), $swapped->hold_expires_at->toDateTimeString());
        $this->assertContains('2026-12-06 10:00', array_column(app(BookingService::class)->availableSlots($service->id, '2026-12-06', '2026-12-06'), 'local_start'));
    }

    public function test_code_verifies_only_its_hold_without_login_accounts_or_confirmation(): void
    {
        [$service] = $this->setupService();
        $this->open();
        Notification::fake();
        $users = User::query()->get()->toArray();
        $codes = OneTimeCode::query()->count();
        $hold = app(BookingService::class)->start($service->id, CarbonImmutable::parse('2026-12-06 07:00:00', 'UTC'), $this->data(), self::JOURNEY);
        $code = '';
        Notification::assertSentOnDemand(BookingCodeNotification::class, function ($notification, $channels, $notifiable) use (&$code) {
            $code = $notification->code;

            return $notifiable->routes['whatsapp'] === self::PHONE && $notification->oneTimeCodeId === null;
        });
        $this->assertTrue(Hash::check($code, $hold->otp_hash));
        $this->refuses('journey', fn () => app(BookingService::class)->verifyCode($hold->id, '966551234568', self::JOURNEY, $code));
        $this->refuses('journey', fn () => app(BookingService::class)->verifyCode($hold->id, self::PHONE, str_repeat('z', 40), $code));
        $this->assertTrue(app(BookingService::class)->verifyCode($hold->id, self::PHONE, self::JOURNEY, $code));
        $this->assertNotNull($hold->fresh()->phone_verified_at);
        $this->assertSame('held', $hold->fresh()->status);
        $this->assertGuest();
        $this->assertSame($users, User::query()->get()->toArray());
        $this->assertSame($codes, OneTimeCode::query()->count());
        $this->assertSame(['held', 'otp_issued', 'otp_sent', 'phone_verified'], DB::table('booking_events')->orderBy('id')->pluck('event')->all());
        foreach (['phone', 'email', 'name', 'city', 'hospital', 'age', 'gender', 'journey_token', 'otp_hash'] as $private) {
            $this->assertArrayNotHasKey($private, $hold->toArray());
        }
    }

    public function test_resend_invalidates_old_code_keeps_expiry_and_limits_across_holds(): void
    {
        [$service] = $this->setupService();
        $this->open();
        Notification::fake();
        $hold = $this->hold($service);
        $engine = app(BookingService::class);
        $engine->sendCode($hold->id, self::PHONE, self::JOURNEY);
        $firstHash = $hold->fresh()->otp_hash;
        $this->refuses('throttle', fn () => $engine->sendCode($hold->id, self::PHONE, self::JOURNEY));
        for ($i = 0; $i < 2; $i++) {
            $this->travel(60)->seconds();
            $engine->sendCode($hold->id, self::PHONE, self::JOURNEY);
        }
        $this->assertNotSame($firstHash, $hold->fresh()->otp_hash);
        $this->assertSame($hold->hold_expires_at->toDateTimeString(), $hold->fresh()->hold_expires_at->toDateTimeString());
        $this->travel(60)->seconds();
        $this->refuses('throttle', fn () => $engine->sendCode($hold->id, self::PHONE, self::JOURNEY));
        $this->travel(3)->minutes();
        $new = $this->hold($service);
        $this->refuses('throttle', fn () => $engine->sendCode($new->id, self::PHONE, self::JOURNEY));
        Notification::assertCount(3);
    }

    public function test_five_wrong_codes_are_persisted_and_cannot_be_reset_by_resending(): void
    {
        [$service] = $this->setupService();
        $this->open();
        Notification::fake();
        $hold = $this->hold($service);
        $engine = app(BookingService::class);
        $engine->sendCode($hold->id, self::PHONE, self::JOURNEY);
        for ($i = 0; $i < 5; $i++) {
            $this->assertFalse($engine->verifyCode($hold->id, self::PHONE, self::JOURNEY, 'wrong'));
        }
        $this->assertSame(5, $hold->fresh()->otp_attempts);
        $this->assertNotNull($hold->fresh()->otp_invalidated_at);
        $this->travel(60)->seconds();
        $this->refuses('throttle', fn () => $engine->sendCode($hold->id, self::PHONE, self::JOURNEY));
        Notification::assertCount(1);
    }

    public function test_actual_channel_uses_booking_purpose_and_sends_outside_transaction(): void
    {
        [$service] = $this->setupService();
        $this->open();
        $this->meta();
        $code = '';
        Http::fake(['graph.facebook.com/v23.0/1122334455/messages' => function ($request) use (&$code) {
            $this->assertSame(0, DB::transactionLevel());
            $this->assertSame(1, Booking::query()->count());
            $code = $request['template']['components'][0]['parameters'][0]['text'];

            return Http::response(['messages' => [['id' => 'wamid.booking']]]);
        }]);
        $hold = app(BookingService::class)->start($service->id, CarbonImmutable::parse('2026-12-06 07:00:00', 'UTC'), $this->data(), self::JOURNEY);
        $this->assertTrue(app(BookingService::class)->verifyCode($hold->id, self::PHONE, self::JOURNEY, $code));
        $this->assertDatabaseHas('whatsapp_message_logs', ['purpose' => 'booking', 'user_id' => null, 'one_time_code_id' => null]);
        Http::assertSentCount(1);
    }

    private function meta(): void
    {
        config(['services.whatsapp' => [
            'driver' => 'meta', 'number' => '966539564429', 'phone_number_id' => '1122334455',
            'access_token' => 'test-token', 'api_version' => 'v23.0', 'login_template' => 'login_code', 'template_language' => 'ar',
        ]]);
    }

    public function test_failed_or_uncertain_send_invalidates_code_without_losing_hold(): void
    {
        [$service] = $this->setupService();
        $this->open();
        $this->meta();
        Http::fake(['graph.facebook.com/v23.0/1122334455/messages' => Http::response(['error' => ['message' => 'failed']], 500)]);
        $hold = $this->hold($service);
        $this->refuses('send', fn () => app(BookingService::class)->sendCode($hold->id, self::PHONE, self::JOURNEY));
        $this->assertNotNull($hold->fresh()->otp_invalidated_at);
        $this->assertNull($hold->fresh()->otp_sent_at);
        $this->assertSame('held', $hold->fresh()->status);
        $this->assertFalse(app(BookingService::class)->verifyCode($hold->id, self::PHONE, self::JOURNEY, '123456'));
        Http::assertSentCount(1);
    }

    public function test_log_driver_does_not_record_booking_code_or_beneficiary_data(): void
    {
        [$service] = $this->setupService();
        $this->open();
        Log::spy();
        $hold = $this->hold($service);
        app(BookingService::class)->sendCode($hold->id, self::PHONE, self::JOURNEY);
        Log::shouldHaveReceived('info')->once()->with('WhatsApp booking code (log driver, not sent)');
        Http::assertNothingSent();
    }

    public function test_invalid_data_cannot_write_or_set_operational_fields(): void
    {
        [$service] = $this->setupService();
        $this->open();
        $this->refuses('input', fn () => $this->hold($service, data: ['age' => 131]));
        $this->refuses('input', fn () => $this->hold($service, data: ['email' => 'invalid']));
        $hold = $this->hold($service, data: ['status' => 'confirmed', 'phone_verified_at' => now(), 'phone' => '+966 55 123 4567']);
        $this->assertSame('held', $hold->status);
        $this->assertNull($hold->phone_verified_at);
        $this->assertSame(self::PHONE, $hold->phone);
    }

    public function test_swap_invalidates_verification_and_old_code(): void
    {
        [$service] = $this->setupService();
        $this->open();
        Notification::fake();
        $hold = $this->hold($service);
        $engine = app(BookingService::class);
        $engine->sendCode($hold->id, self::PHONE, self::JOURNEY);
        $code = '';
        Notification::assertSentOnDemand(BookingCodeNotification::class, function ($n) use (&$code) {
            $code = $n->code;

            return true;
        });
        $this->assertTrue($engine->verifyCode($hold->id, self::PHONE, self::JOURNEY, $code));
        $swapped = $this->hold($service, '09:00');
        $this->assertNull($swapped->phone_verified_at);
        $this->assertFalse($engine->verifyCode($hold->id, self::PHONE, self::JOURNEY, $code));
    }

    public function test_delivery_failure_invalidates_only_the_matching_generation(): void
    {
        [$service] = $this->setupService();
        $this->open();
        Notification::fake();
        $hold = $this->hold($service);
        $engine = app(BookingService::class);
        $engine->sendCode($hold->id, self::PHONE, self::JOURNEY);
        $oldGeneration = $hold->fresh()->otp_generation;
        $this->travel(60)->seconds();
        $engine->sendCode($hold->id, self::PHONE, self::JOURNEY);
        $setting = WhatsAppSetting::factory()->create();
        $oldMessage = WhatsAppMessageLog::factory()->create([
            'environment' => 'test', 'purpose' => 'booking', 'booking_id' => $hold->id,
            'booking_otp_generation' => $oldGeneration, 'wamid' => 'wamid.old',
        ]);
        $newMessage = WhatsAppMessageLog::factory()->create([
            'environment' => 'test', 'purpose' => 'booking', 'booking_id' => $hold->id,
            'booking_otp_generation' => $hold->fresh()->otp_generation, 'wamid' => 'wamid.new',
        ]);
        $deliver = function ($message) use ($setting) {
            return app(WhatsAppWebhook::class)->process([
                'entry' => [['changes' => [['field' => 'messages', 'value' => [
                    'metadata' => ['phone_number_id' => $setting->test_phone_number_id],
                    'statuses' => [['id' => $message->wamid, 'status' => 'failed']],
                ]]]]],
            ], [WhatsAppEnvironment::Test]);
        };
        $this->assertSame(1, $deliver($oldMessage)['applied']);
        $this->assertNull($hold->fresh()->otp_invalidated_at);
        $this->assertSame(1, $deliver($newMessage)['applied']);
        $this->assertNotNull($hold->fresh()->otp_invalidated_at);
        $this->assertNull($hold->fresh()->phone_verified_at);
        $this->assertSame(0, $deliver($newMessage)['applied']);
        $this->assertSame(1, DB::table('booking_events')->where('event', 'otp_delivery_failed')->count());
        Notification::assertCount(2);
    }

    public function test_unconfirmed_meta_acceptance_invalidates_code(): void
    {
        [$service] = $this->setupService();
        $this->open();
        $this->meta();
        Http::fake(['graph.facebook.com/v23.0/1122334455/messages' => Http::response([])]);
        $hold = $this->hold($service);
        $this->refuses('send', fn () => app(BookingService::class)->sendCode($hold->id, self::PHONE, self::JOURNEY));
        $this->assertNotNull($hold->fresh()->otp_invalidated_at);
        $this->assertDatabaseHas('whatsapp_message_logs', ['purpose' => 'booking', 'send_status' => 'uncertain']);
        Http::assertSentCount(1);
    }

    public function test_late_send_completion_cannot_validate_a_swapped_hold(): void
    {
        [$service] = $this->setupService();
        $this->open();
        $this->meta();
        $hold = $this->hold($service);
        Http::fake(['graph.facebook.com/v23.0/1122334455/messages' => function () use ($service) {
            $this->hold($service, '09:00');

            return Http::response(['messages' => [['id' => 'wamid.late']]]);
        }]);
        app(BookingService::class)->sendCode($hold->id, self::PHONE, self::JOURNEY);
        $this->assertNull($hold->fresh()->otp_sent_at);
        $this->assertNull($hold->fresh()->otp_hash);
        $this->assertSame('09:00', $hold->fresh()->starts_at->format('H:i'));
        Http::assertSentCount(1);
    }

    public function test_provider_selection_balances_active_bookings_then_id(): void
    {
        [$service, $first] = $this->setupService();
        $second = ServiceProvider::factory()->create();
        $service->providers()->attach($second);
        app(AvailabilityService::class)->createRule(User::factory()->admin()->create(), $second, [
            'weekday' => 0, 'start_time' => '09:00', 'end_time' => '16:00',
            'delivery_method' => 'remote', 'effective_from' => '2026-12-06',
        ]);
        $this->open();
        $one = $this->hold($service);
        $two = $this->hold($service, '09:00', ['phone' => '966551234568']);
        $this->assertSame($first->id, $one->reserved_provider_id);
        $this->assertSame($second->id, $two->reserved_provider_id);
    }

    public function test_failed_event_rolls_back_hold_without_exposing_query_bindings(): void
    {
        [$service] = $this->setupService();
        $this->open();
        Log::spy();
        DB::listen(function ($query) {
            if (str_starts_with($query->sql, 'insert into "booking_events"') || str_starts_with($query->sql, 'insert into `booking_events`')) {
                throw new QueryException('testing', 'insert into booking_events values (?)', ['private beneficiary value'], new \PDOException('failed'));
            }
        });
        try {
            $this->hold($service);
            $this->fail('Expected storage failure.');
        } catch (\RuntimeException $error) {
            $this->assertSame('Booking database operation failed.', $error->getMessage());
            $this->assertNull($error->getPrevious());
        }
        $this->assertDatabaseCount('bookings', 0);
        $this->assertDatabaseCount('booking_events', 0);
        Log::shouldHaveReceived('error')->once()->withArgs(fn ($message, $context) => ! str_contains(json_encode($context), 'private beneficiary value'));
    }

    public function test_lockout_lasts_fifteen_minutes_from_the_fifth_failure(): void
    {
        [$service] = $this->setupService();
        $this->open();
        Notification::fake();
        $hold = $this->hold($service);
        $engine = app(BookingService::class);
        $engine->sendCode($hold->id, self::PHONE, self::JOURNEY);
        for ($i = 0; $i < 4; $i++) {
            $this->assertFalse($engine->verifyCode($hold->id, self::PHONE, self::JOURNEY, 'wrong'));
        }
        $this->travel(2)->minutes();
        $this->assertFalse($engine->verifyCode($hold->id, self::PHONE, self::JOURNEY, 'wrong'));
        $this->travel(13)->minutes(); // first failure is now 15 minutes old, fifth is not.
        $new = $this->hold($service);
        $this->refuses('throttle', fn () => $engine->sendCode($new->id, self::PHONE, self::JOURNEY));
        $this->travel(2)->minutes();
        $engine->sendCode($new->id, self::PHONE, self::JOURNEY);
        Notification::assertCount(2);
    }

    public function test_issuing_code_inside_outer_transaction_is_refused_before_any_write(): void
    {
        [$service] = $this->setupService();
        $this->open();
        Notification::fake();
        try {
            DB::transaction(fn () => app(BookingService::class)->start($service->id, CarbonImmutable::parse('2026-12-06 07:00', 'UTC'), $this->data(), self::JOURNEY));
            $this->fail('Expected a transaction boundary refusal.');
        } catch (\LogicException $e) {
            $this->assertSame('Booking code delivery must run outside a transaction.', $e->getMessage());
        }
        $this->assertDatabaseCount('bookings', 0);
        Notification::assertNothingSent();
    }

    public function test_failed_message_metadata_storage_invalidates_the_code(): void
    {
        [$service] = $this->setupService();
        $this->open();
        $this->meta();
        Http::fake(['graph.facebook.com/v23.0/1122334455/messages' => Http::response(['messages' => [['id' => 'wamid.storage']]])]);
        $hold = $this->hold($service);
        Event::listen('eloquent.creating: '.WhatsAppMessageLog::class, function () {
            throw new \RuntimeException('Simulated metadata storage failure.');
        });
        $this->refuses('send', fn () => app(BookingService::class)->sendCode($hold->id, self::PHONE, self::JOURNEY));
        $this->assertNotNull($hold->fresh()->otp_invalidated_at);
        $this->assertNull($hold->fresh()->otp_sent_at);
        Http::assertSentCount(1);
    }

    public function test_repeat_replaces_reservation_when_old_provider_loses_eligibility(): void
    {
        [$service, $first] = $this->setupService();
        $second = ServiceProvider::factory()->create();
        $service->providers()->attach($second);
        app(AvailabilityService::class)->createRule(User::factory()->admin()->create(), $second, [
            'weekday' => 0, 'start_time' => '09:00', 'end_time' => '16:00',
            'delivery_method' => 'remote', 'effective_from' => '2026-12-06',
        ]);
        $this->open();
        $hold = $this->hold($service);
        $this->assertSame($first->id, $hold->reserved_provider_id);
        $service->providers()->detach($first);
        $repeat = $this->hold($service);
        $this->assertSame($hold->id, $repeat->id);
        $this->assertSame($second->id, $repeat->reserved_provider_id);
        $this->assertSame($hold->hold_expires_at->toDateTimeString(), $repeat->hold_expires_at->toDateTimeString());
        $this->assertNull($repeat->otp_hash);
    }

    public function test_failed_capacity_never_sends_a_code(): void
    {
        [$service] = $this->setupService();
        $this->open();
        Notification::fake();
        $this->hold($service);
        $this->refuses('slot', fn () => app(BookingService::class)->start($service->id, CarbonImmutable::parse('2026-12-06 07:00:00', 'UTC'), $this->data(['phone' => '966551234568']), self::JOURNEY));
        Notification::assertNothingSent();
        $this->assertDatabaseCount('bookings', 1);
    }

    /** @return array<string, array{0: string, 1: string}> */
    public static function modeSwitches(): array
    {
        return ['demo to live' => ['demo', 'live'], 'live to demo' => ['live', 'demo']];
    }

    #[DataProvider('modeSwitches')]
    public function test_switching_mode_in_the_same_journey_opens_a_separate_hold(string $from, string $to): void
    {
        [$service] = $this->setupService();
        $this->open();
        Notification::fake();
        $engine = app(BookingService::class);
        config(['anis_booking.mode' => $from]);
        $first = $this->hold($service);
        $engine->sendCode($first->id, self::PHONE, self::JOURNEY);
        $code = Notification::sentNotifications()[AnonymousNotifiable::class][''][BookingCodeNotification::class][0]['notification']->code;
        $before = $first->fresh()->getAttributes();

        config(['anis_booking.mode' => $to]);
        $second = $this->hold($service);
        $this->assertNotSame($first->id, $second->id);
        $this->assertSame([$from === 'demo', $to === 'demo'], [$first->fresh()->is_demo, $second->fresh()->is_demo]);
        $this->assertNull($second->fresh()->otp_hash);
        // The same request again neither renews nor repeats the new hold.
        $this->travel(61)->seconds();
        $this->assertSame($second->id, $this->hold($service)->id);
        $this->assertEquals($second->hold_expires_at, $second->fresh()->hold_expires_at);
        foreach (['confirm', 'verify', 'send'] as $operation) {
            $this->refuses('journey', fn () => match ($operation) {
                'confirm' => $engine->confirm($first->id, self::PHONE, self::JOURNEY),
                'verify' => $engine->verifyCode($first->id, self::PHONE, self::JOURNEY, $code),
                'send' => $engine->sendCode($first->id, self::PHONE, self::JOURNEY),
            });
        }
        $this->assertSame($before, $first->fresh()->getAttributes());

        // Back in its own mode the first hold continues, with its own code and expiry.
        config(['anis_booking.mode' => $from]);
        $this->assertSame('confirmed', $engine->verifyAndConfirm($first->id, self::PHONE, self::JOURNEY, $code)->status);
        $this->assertSame('held', $second->fresh()->status);
        $this->refuses('journey', fn () => $this->hold($service, '12:00'));
        // A journey confirmed in one mode has not ended in the other.
        config(['anis_booking.mode' => $to]);
        $this->assertSame($second->id, $this->hold($service)->id);
    }

    #[DataProvider('modeSwitches')]
    public function test_correcting_the_phone_never_moves_a_hold_of_the_other_mode(string $from, string $to): void
    {
        [$service] = $this->setupService();
        $this->open();
        config(['anis_booking.mode' => $from]);
        $first = $this->hold($service);
        $before = $first->fresh()->getAttributes();
        $this->travel(1)->minutes();
        config(['anis_booking.mode' => $to]);
        $second = app(BookingService::class)->hold($service->id, CarbonImmutable::parse('2026-12-06 07:00', 'UTC'),
            $this->data(['phone' => '966551234568']), self::JOURNEY, $first->id);
        $this->assertSame($before, $first->fresh()->getAttributes());
        $this->assertSame(300, (int) CarbonImmutable::now('UTC')->diffInSeconds($second->hold_expires_at));
        $this->assertDatabaseMissing('booking_events', ['event' => 'hold_released']);
    }

    #[DataProvider('modeSwitches')]
    public function test_other_mode_never_blocks_a_different_journey_of_the_same_phone(string $from, string $to): void
    {
        [$service] = $this->setupService();
        $this->open();
        config(['anis_booking.mode' => $from]);
        $first = $this->hold($service);
        $before = $first->fresh()->getAttributes();
        $other = 'another-secure-random-session-token-32b';

        config(['anis_booking.mode' => $to]);
        $second = $this->hold($service, journey: $other);
        $this->assertNotSame($first->id, $second->id);
        $this->assertSame($before, $first->fresh()->getAttributes());
        // One open journey per phone still holds inside each mode.
        $this->refuses('journey', fn () => $this->hold($service, '09:00'));
        config(['anis_booking.mode' => $from]);
        $this->refuses('journey', fn () => $this->hold($service, '09:00', journey: $other));

        // Not even an overdue hold of the other mode is touched.
        $this->travel(6)->minutes();
        config(['anis_booking.mode' => $to]);
        $this->hold($service, '09:00');
        $this->assertSame($before, $first->fresh()->getAttributes());
    }

    #[DataProvider('modeSwitches')]
    public function test_code_limits_of_a_phone_are_not_reset_by_switching_mode(string $from, string $to): void
    {
        [$service] = $this->setupService();
        $this->open();
        Notification::fake();
        config(['anis_booking.mode' => $from]);
        app(BookingService::class)->sendCode($this->hold($service)->id, self::PHONE, self::JOURNEY);
        config(['anis_booking.mode' => $to]);
        $second = $this->hold($service);
        $this->refuses('throttle', fn () => app(BookingService::class)->sendCode($second->id, self::PHONE, self::JOURNEY));
        Notification::assertCount(1);
    }
}
