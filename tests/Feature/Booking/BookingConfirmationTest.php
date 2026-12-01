<?php

namespace Tests\Feature\Booking;

use App\Models\Booking;
use App\Models\OneTimeCode;
use App\Models\Service;
use App\Models\ServiceProvider;
use App\Models\User;
use App\Notifications\BookingConfirmationNotification;
use App\Services\Availability\AvailabilityImpact;
use App\Services\Availability\AvailabilityService;
use App\Services\Booking\BookingRefused;
use App\Services\Booking\BookingService;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class BookingConfirmationTest extends TestCase
{
    use DatabaseMigrations;

    private const JOURNEY = 'a-secure-random-session-token-with-32-bytes';

    private const PHONE = '966551234567';

    private const GRAPH = 'graph.facebook.com/v23.0/1122334455/messages';

    private Service $service;

    private ServiceProvider $provider;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-12-01 06:00:00', 'UTC'));
        Http::preventStrayRequests();
        $this->service = Service::factory()->active()->create(['duration_minutes' => 60]);
        $this->provider = ServiceProvider::factory()->create();
        $this->service->providers()->attach($this->provider);
        app(AvailabilityService::class)->createRule(User::factory()->admin()->create(), $this->provider, [
            'weekday' => 0, 'start_time' => '09:00', 'end_time' => '16:00',
            'delivery_method' => 'remote', 'effective_from' => '2026-12-06',
        ]);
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

    /** A verified hold as hold(), sendCode() and verifyCode() leave it (covered in E2). */
    private function verified(array $extra = []): Booking
    {
        return Booking::factory()->create($extra + [
            'service_id' => $this->service->id, 'reserved_provider_id' => $this->provider->id,
            'phone' => self::PHONE, 'journey_token' => hash('sha256', self::JOURNEY),
            'starts_at' => '2026-12-06 07:00:00', 'ends_at' => '2026-12-06 08:00:00', 'duration_minutes' => 60,
            'hold_expires_at' => now()->addMinutes(5), 'phone_verified_at' => now(), 'is_demo' => true,
        ]);
    }

    private function data(): array
    {
        return ['name' => 'اسم تجريبي', 'email' => 'person@example.test', 'phone' => self::PHONE,
            'city' => 'الرياض', 'hospital' => 'مستشفى تجريبي', 'age' => 40, 'gender' => 'female'];
    }

    private function confirm(Booking $booking, string $phone = self::PHONE, string $journey = self::JOURNEY): Booking
    {
        return app(BookingService::class)->confirm($booking->id, $phone, $journey);
    }

    private function refuses(string $reason, Closure $action): void
    {
        try {
            $action();
        } catch (BookingRefused $e) {
            $this->assertSame($reason, $e->reason);
            $this->assertSame(0, Booking::query()->whereNotNull('reference')->count());
            Notification::assertNothingSent();

            return;
        }
        $this->fail('Expected booking refusal: '.$reason);
    }

    private function meta(string $template = 'booking_confirmed'): void
    {
        config(['services.whatsapp' => [
            'driver' => 'meta', 'number' => '966539564429', 'phone_number_id' => '1122334455',
            'access_token' => 'test-token', 'api_version' => 'v23.0', 'login_template' => 'login_code', 'template_language' => 'ar',
        ], 'anis_booking.confirmation_template' => $template]);
    }

    private function events(): array
    {
        return DB::table('booking_events')->orderBy('id')->pluck('event')->all();
    }

    public function test_full_journey_confirms_consumes_code_and_records_events_without_account(): void
    {
        $this->meta();
        $users = User::query()->count();
        $code = '';
        $seen = [];
        Http::fake([self::GRAPH => function ($request) use (&$code, &$seen) {
            // Observed here, asserted below: confirm() swallows anything thrown while sending.
            $seen[$request['template']['name']] = [DB::transactionLevel(), Booking::query()->sole()->status];
            if ($request['template']['name'] === 'login_code') {
                $code = $request['template']['components'][0]['parameters'][0]['text'];
            }

            return Http::response(['messages' => [['id' => 'wamid.'.$request['template']['name']]]]);
        }]);
        $engine = app(BookingService::class);
        $hold = $engine->start($this->service->id, CarbonImmutable::parse('2026-12-06 07:00', 'UTC'), $this->data(), self::JOURNEY);
        $this->assertTrue($engine->verifyCode($hold->id, self::PHONE, self::JOURNEY, $code));

        $booking = $this->confirm($hold);

        $this->assertSame(['login_code' => [0, 'held'], 'booking_confirmed' => [0, 'confirmed']], $seen);
        $this->assertSame('confirmed', $booking->status);
        $this->assertMatchesRegularExpression('/^ANS-[2-9A-HJKMNP-Z]{8}$/', $booking->reference);
        $stored = $booking->fresh();
        $this->assertNotNull($stored->confirmed_at);
        $this->assertNotNull($stored->otp_consumed_at);
        $this->assertSame('sent', $stored->confirmation_status);
        $this->assertSame(['held', 'otp_issued', 'otp_sent', 'phone_verified', 'confirmed', 'confirmation_sent'], $this->events());
        Http::assertSent(fn ($request) => $request['template']['name'] === 'booking_confirmed'
            && $request['to'] === self::PHONE
            && $request['template']['components'] === [['type' => 'body', 'parameters' => [
                ['type' => 'text', 'text' => $booking->reference],
                ['type' => 'text', 'text' => $this->service->name],
                ['type' => 'text', 'text' => 'عن بُعد'],
                ['type' => 'text', 'text' => '2026-12-06 10:00'],
            ]]]);
        $this->assertDatabaseHas('whatsapp_message_logs', [
            'purpose' => 'booking_confirmation', 'booking_id' => $booking->id, 'booking_otp_generation' => null, 'send_status' => 'accepted',
        ]);
        $this->assertGuest();
        $this->assertSame($users, User::query()->count());
        $this->assertSame(0, OneTimeCode::query()->count());
        // The consumed code is of no further use.
        $this->expectException(BookingRefused::class);
        $engine->verifyCode($hold->id, self::PHONE, self::JOURNEY, $code);
    }

    public function test_repeated_confirmation_returns_the_same_booking_and_sends_once(): void
    {
        Notification::fake();
        $hold = $this->verified();
        $first = $this->confirm($hold);
        // Even long after the hold would have expired.
        $this->travel(1)->hours();
        $repeat = $this->confirm($hold);
        $this->assertSame($first->reference, $repeat->reference);
        $this->assertEquals($first->confirmed_at, $repeat->confirmed_at);
        Notification::assertSentOnDemandTimes(BookingConfirmationNotification::class, 1);
        $this->assertSame(['confirmed', 'confirmation_sent'], $this->events());
    }

    public function test_confirmed_booking_keeps_capacity_and_ends_its_journey(): void
    {
        Notification::fake();
        $this->confirm($this->verified());
        $this->travel(10)->minutes();
        $slots = array_column(app(BookingService::class)->availableSlots($this->service->id, '2026-12-06', '2026-12-06'), 'local_start');
        $this->assertNotContains('2026-12-06 10:00', $slots);
        $this->assertContains('2026-12-06 11:30', $slots);
        $this->expectExceptionObject(new BookingRefused('journey'));
        app(BookingService::class)->hold($this->service->id, CarbonImmutable::parse('2026-12-06 10:00', 'UTC'), $this->data(), self::JOURNEY);
    }

    #[DataProvider('unconfirmable')]
    public function test_unusable_hold_is_refused(array $attributes, string $reason): void
    {
        Notification::fake();
        $hold = $this->verified($attributes);
        $this->refuses($reason, fn () => $this->confirm($hold));
    }

    public static function unconfirmable(): array
    {
        return [
            'not verified' => [['phone_verified_at' => null], 'unverified'],
            'code invalidated' => [['otp_invalidated_at' => '2026-12-01 05:59:00'], 'unverified'],
            'code consumed' => [['otp_consumed_at' => '2026-12-01 05:59:00'], 'unverified'],
            'cancelled' => [['status' => 'cancelled'], 'journey'],
        ];
    }

    public function test_slot_that_already_started_is_refused(): void
    {
        Notification::fake();
        $hold = $this->verified(['hold_expires_at' => '2026-12-06 07:30:00']);
        $this->travelTo(CarbonImmutable::parse('2026-12-06 07:00:00', 'UTC'));
        $this->refuses('slot', fn () => $this->confirm($hold));
    }

    public function test_expired_hold_is_refused_and_recorded(): void
    {
        Notification::fake();
        $hold = $this->verified();
        $this->travel(5)->minutes();
        $this->refuses('journey', fn () => $this->confirm($hold));
        $this->assertSame('expired', $hold->fresh()->status);
        $this->assertSame(['expired'], $this->events());
    }

    public function test_other_journey_other_phone_and_closed_gate_are_refused(): void
    {
        Notification::fake();
        $hold = $this->verified();
        $this->refuses('journey', fn () => $this->confirm($hold, journey: str_repeat('x', 40)));
        $this->refuses('journey', fn () => $this->confirm($hold, '966551234568'));
        config(['anis_booking.mode' => 'off']);
        $this->refuses('closed', fn () => $this->confirm($hold));
        $this->assertSame('held', $hold->fresh()->status);
    }

    #[DataProvider('lostValidity')]
    public function test_hold_that_lost_its_validity_is_refused(string $change): void
    {
        Notification::fake();
        $hold = $this->verified();
        match ($change) {
            'service' => DB::table('services')->update(['is_active' => false]),
            'account' => DB::table('users')->where('id', $this->provider->user_id)->update(['status' => 'suspended']),
            'eligibility' => DB::table('service_eligibilities')->delete(),
            'availability' => DB::table('availability_rules')->update(['end_time' => '10:30:00']),
        };
        $this->refuses('slot', fn () => $this->confirm($hold));
        $this->assertSame('held', $hold->fresh()->status);
    }

    public static function lostValidity(): array
    {
        return [['service'], ['account'], ['eligibility'], ['availability']];
    }

    public function test_overlap_and_buffer_with_a_confirmed_booking_are_refused(): void
    {
        Notification::fake();
        $hold = $this->verified();
        // Starts five minutes after this hold ends: inside the ten minute buffer.
        Booking::factory()->create([
            'service_id' => $this->service->id, 'reserved_provider_id' => $this->provider->id, 'status' => 'confirmed', 'is_demo' => true,
            'starts_at' => '2026-12-06 08:05:00', 'ends_at' => '2026-12-06 09:05:00',
        ]);
        $this->refuses('slot', fn () => $this->confirm($hold));
    }

    public function test_lead_time_is_not_applied_again_to_a_held_slot(): void
    {
        Notification::fake();
        $this->travelTo(CarbonImmutable::parse('2026-12-06 04:00:00', 'UTC'));
        $this->assertSame('confirmed', $this->confirm($this->verified())->status);
    }

    #[DataProvider('failedSends')]
    public function test_failed_notice_keeps_the_booking_confirmed_and_is_not_repeated(string $failure, string $status, string $logged): void
    {
        $this->meta();
        Http::fake([self::GRAPH => match ($failure) {
            'rejected' => Http::response(['error' => ['code' => 132001, 'message' => 'no template']], 400),
            'server' => Http::response([], 500),
            'connection' => fn () => throw new ConnectionException('timed out'),
            'no id' => Http::response([]),
        }]);
        $hold = $this->verified();
        $this->assertSame('confirmed', $this->confirm($hold)->status);
        $this->confirm($hold);
        $this->assertSame($status, $hold->fresh()->confirmation_status);
        $this->assertNotNull($hold->fresh()->confirmation_attempted_at);
        $this->assertSame(['confirmed', 'confirmation_'.$status], $this->events());
        $this->assertDatabaseHas('whatsapp_message_logs', ['purpose' => 'booking_confirmation', 'send_status' => $logged]);
        $this->assertDatabaseCount('whatsapp_message_logs', 1);
    }

    public static function failedSends(): array
    {
        return [
            ['rejected', 'failed', 'rejected'], ['server', 'uncertain', 'uncertain'],
            ['connection', 'uncertain', 'uncertain'], ['no id', 'uncertain', 'uncertain'],
        ];
    }

    public function test_missing_template_sends_nothing_and_keeps_the_booking(): void
    {
        $this->meta('');
        Http::fake();
        $this->assertSame('confirmed', $this->confirm($this->verified())->status);
        $this->assertSame('failed', Booking::query()->sole()->confirmation_status);
        $this->assertDatabaseHas('whatsapp_message_logs', ['send_status' => 'blocked', 'error_code' => 'missing_template']);
        Http::assertNothingSent();
    }

    public function test_log_driver_records_no_booking_details(): void
    {
        Log::spy();
        $this->confirm($this->verified());
        Log::shouldHaveReceived('info')->once()->with('WhatsApp booking confirmation (log driver, not sent)');
        Http::assertNothingSent();
    }

    public function test_failed_event_rolls_back_the_confirmation_and_sends_nothing(): void
    {
        Notification::fake();
        $hold = $this->verified();
        $this->failEvent('confirmed');
        try {
            $this->confirm($hold);
            $this->fail('Expected storage failure.');
        } catch (\RuntimeException $error) {
            $this->assertSame('Booking database operation failed.', $error->getMessage());
        }
        $fresh = $hold->fresh();
        $this->assertSame(['held', null, null, null], [$fresh->status, $fresh->reference, $fresh->otp_consumed_at, $fresh->confirmation_status]);
        Notification::assertNothingSent();
    }

    public function test_unrecorded_notice_outcome_keeps_the_booking_and_does_not_resend(): void
    {
        Notification::fake();
        $hold = $this->verified();
        $this->failEvent('confirmation_sent');
        $this->assertSame('confirmed', $this->confirm($hold)->status);
        $this->confirm($hold);
        $this->assertSame('pending', $hold->fresh()->confirmation_status);
        Notification::assertSentOnDemandTimes(BookingConfirmationNotification::class, 1);
    }

    private function failEvent(string $event): void
    {
        DB::listen(function ($query) use ($event) {
            if (preg_match('/^insert into .booking_events/', $query->sql) && in_array($event, $query->bindings, true)) {
                throw new QueryException('testing', $query->sql, $query->bindings, new \PDOException('failed'));
            }
        });
    }

    public function test_confirming_inside_an_outer_transaction_is_refused(): void
    {
        $hold = $this->verified();
        try {
            DB::transaction(fn () => $this->confirm($hold));
            $this->fail('Expected a transaction boundary refusal.');
        } catch (\LogicException) {
            $this->assertSame('held', $hold->fresh()->status);
        }
    }
}
