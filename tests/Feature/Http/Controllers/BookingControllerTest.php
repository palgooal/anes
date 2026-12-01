<?php

namespace Tests\Feature\Http\Controllers;

use App\Models\Booking;
use App\Models\OneTimeCode;
use App\Models\Service;
use App\Models\ServiceProvider;
use App\Models\User;
use App\Notifications\BookingCodeNotification;
use App\Notifications\BookingConfirmationNotification;
use App\Services\Availability\AvailabilityImpact;
use App\Services\Availability\AvailabilityService;
use App\Services\Availability\ProvisionalAvailabilityImpact;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class BookingControllerTest extends TestCase
{
    use DatabaseMigrations;

    private const PHONE = '966551234567';

    private const SLOT = '2026-12-06T07:00:00+00:00';

    private Service $service;

    private ServiceProvider $provider;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-12-01 06:00:00', 'UTC'));
        Http::preventStrayRequests();
        $this->service = Service::factory()->active()->create(['name' => 'خدمة فعلية', 'duration_minutes' => 60]);
        $this->provider = ServiceProvider::factory()->create();
        $this->service->providers()->attach($this->provider);
        app(AvailabilityService::class)->createRule(User::factory()->admin()->create(), $this->provider, [
            'weekday' => 0, 'start_time' => '09:00', 'end_time' => '16:00',
            'delivery_method' => 'remote', 'effective_from' => '2026-12-06',
        ]);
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
        Notification::fake();
    }

    private function payload(array $extra = []): array
    {
        return $extra + ['service_id' => $this->service->id, 'starts_at' => self::SLOT,
            'name' => 'اسم تجريبي', 'email' => 'person@example.test', 'phone' => '٠٥٥١٢٣٤٥٦٧',
            'city' => 'الرياض', 'hospital' => 'مستشفى تجريبي', 'age' => '٤٠', 'gender' => 'female'];
    }

    private function start(array $extra = [])
    {
        return $this->postJson(route('booking.start'), $this->payload($extra));
    }

    private function slots(): array
    {
        return $this->getJson(route('booking.slots', ['service' => $this->service->id]))->assertOk()->json('slots.*.starts_at');
    }

    private function code(): string
    {
        $code = '';
        Notification::assertSentOnDemand(BookingCodeNotification::class, function ($notification) use (&$code) {
            $code = $notification->code;

            return true;
        });

        return $code;
    }

    public function test_home_shows_only_active_services_and_a_closed_gate_by_default(): void
    {
        Service::factory()->create(['name' => 'خدمة موقوفة']);

        $booking = $this->get(route('home'))->assertOk()->viewData('booking');

        $this->assertFalse($booking['open']);
        $this->assertSame([['id' => $this->service->id, 'name' => 'خدمة فعلية', 'description' => $this->service->description]], $booking['services']);
    }

    public function test_home_escapes_service_names_inside_the_page_script(): void
    {
        DB::table('services')->update(['name' => '</script><script>alert(1)</script>']);
        $this->get(route('home'))->assertOk()->assertDontSee('<script>alert(1)', false);
    }

    public function test_home_is_shown_with_booking_closed_when_the_services_cannot_be_read(): void
    {
        $this->open();
        $failing = true;
        DB::listen(function ($query) use (&$failing) {
            if ($failing && str_contains($query->sql, 'services')) {
                throw new \RuntimeException('failed');
            }
        });
        $open = $this->get(route('home'))->assertOk()->viewData('booking')['open'];
        $failing = false;
        $this->assertFalse($open);
    }

    #[DataProvider('closedGates')]
    public function test_closed_gate_refuses_every_booking_route(string $mode, bool $real): void
    {
        if ($real) {
            $this->open();
        } else {
            $this->app->bind(AvailabilityImpact::class, ProvisionalAvailabilityImpact::class);
        }
        config(['anis_booking.mode' => $mode]);
        $this->withSession(['booking' => ['id' => 1, 'phone' => self::PHONE, 'journey' => str_repeat('a', 64)]]);
        $this->getJson(route('booking.slots', ['service' => $this->service->id]))->assertForbidden()->assertJson(['reason' => 'closed']);
        $this->start()->assertForbidden()->assertJson(['reason' => 'closed']);
        $this->postJson(route('booking.resend'))->assertForbidden();
        $this->postJson(route('booking.confirm'), ['code' => '123456'])->assertForbidden();
        $this->assertDatabaseCount('bookings', 0);
    }

    public static function closedGates(): array
    {
        return ['off' => ['off', true], 'provisional impact in demo' => ['demo', false], 'provisional impact in live' => ['live', false]];
    }

    public function test_full_journey_confirms_without_login_and_reveals_only_the_allowed_fields(): void
    {
        $this->open();
        Log::spy();
        $users = User::query()->count();
        $this->assertContains(self::SLOT, $this->slots());

        $start = $this->start()->assertOk();
        $start->assertJson(['code_sent' => true, 'notice' => null, 'seconds_left' => 300]);
        $this->assertSame(['code_sent', 'notice', 'resend_in', 'seconds_left', 'booking'], array_keys($start->json()));
        $this->assertStringContainsString('no-store', $start->headers->get('Cache-Control'));
        $this->assertDatabaseHas('bookings', ['phone' => self::PHONE, 'age' => 40, 'status' => 'held', 'is_demo' => true]);

        $code = $this->code();
        $this->postJson(route('booking.confirm'), ['code' => $code === '000000' ? '111111' : '000000'])
            ->assertUnprocessable()->assertJson(['reason' => 'code']);
        $confirmed = $this->postJson(route('booking.confirm'), ['code' => $code])->assertOk();

        $booking = Booking::query()->sole();
        $this->assertSame('confirmed', $booking->status);
        $this->assertSame(['booking' => [
            'reference' => $booking->reference, 'service' => 'خدمة فعلية', 'local_start' => '2026-12-06 10:00', 'method' => 'عن بُعد',
        ]], $confirmed->json());
        // A lost answer is safe to ask for again.
        $this->assertSame($confirmed->json(), $this->postJson(route('booking.confirm'), ['code' => $code])->assertOk()->json());
        Notification::assertSentOnDemandTimes(BookingConfirmationNotification::class, 1);
        $this->assertGuest();
        $this->assertSame($users, User::query()->count());
        $this->assertSame(0, OneTimeCode::query()->count());
        Log::shouldNotHaveReceived('error');
    }

    public function test_replayed_start_never_books_twice_but_choosing_a_slot_starts_a_new_journey(): void
    {
        $this->open();
        $this->start();
        $this->postJson(route('booking.confirm'), ['code' => $this->code()])->assertOk();
        $this->start(['starts_at' => '2026-12-06T10:00:00+00:00'])->assertConflict()->assertJson(['reason' => 'journey']);
        $this->assertDatabaseCount('bookings', 1);

        $this->travel(2)->minutes();
        $this->assertNotContains(self::SLOT, $this->slots());
        $this->start(['starts_at' => '2026-12-06T10:00:00+00:00'])->assertOk();
        $this->assertDatabaseCount('bookings', 2);
    }

    public function test_invalid_fields_are_refused_with_messages_and_nothing_is_written_or_sent(): void
    {
        $this->open();
        $this->postJson(route('booking.start'))->assertUnprocessable()
            ->assertJsonValidationErrors(['service_id', 'starts_at', 'name', 'email', 'phone', 'city', 'hospital', 'age', 'gender']);
        $this->start(['phone' => '0123', 'age' => '-5', 'email' => 'x', 'gender' => 'other'])->assertUnprocessable()
            ->assertJsonValidationErrors(['phone' => 'اكتب رقم جوال صحيحًا، مثل 05XXXXXXXX.', 'age', 'email', 'gender']);
        $this->start(['starts_at' => 'tomorrow', 'name' => ['x']])->assertUnprocessable()->assertJsonValidationErrors(['starts_at', 'name']);
        $this->start(['phone' => ['x']])->assertUnprocessable();
        $this->assertDatabaseCount('bookings', 0);
        Notification::assertNothingSent();
    }

    public function test_client_cannot_set_operational_fields_or_name_another_hold(): void
    {
        $this->open();
        $this->start(['status' => 'confirmed', 'phone_verified_at' => now(), 'id' => 99])->assertOk();
        $this->assertDatabaseHas('bookings', ['status' => 'held', 'phone_verified_at' => null]);
        $code = $this->code();
        $id = Booking::query()->sole()->id;

        $this->flushSession();
        $this->postJson(route('booking.confirm'), ['code' => $code, 'id' => $id, 'phone' => self::PHONE])->assertConflict()->assertJson(['reason' => 'journey']);
        $this->postJson(route('booking.resend'), ['id' => $id])->assertConflict();
        $this->assertSame('held', Booking::query()->sole()->status);
    }

    public function test_unlisted_demo_number_gets_no_hold_and_no_code(): void
    {
        $this->open();
        $this->start(['phone' => '0559999999'])->assertForbidden()->assertJson(['reason' => 'closed']);
        $this->assertDatabaseCount('bookings', 0);
        Notification::assertNothingSent();
    }

    public function test_taken_slot_is_refused_without_sending_a_code(): void
    {
        $this->open();
        Booking::factory()->create(['service_id' => $this->service->id, 'reserved_provider_id' => $this->provider->id,
            'status' => 'confirmed', 'is_demo' => true, 'starts_at' => '2026-12-06 07:00:00', 'ends_at' => '2026-12-06 08:00:00']);
        $this->assertNotContains(self::SLOT, $this->slots());
        $this->start()->assertConflict()->assertJson(['reason' => 'slot']);
        Notification::assertNothingSent();
    }

    public function test_demo_bookings_and_real_bookings_do_not_block_or_change_each_other(): void
    {
        $this->open();
        $real = Booking::factory()->create(['service_id' => $this->service->id, 'reserved_provider_id' => $this->provider->id,
            'status' => 'confirmed', 'starts_at' => '2026-12-06 07:00:00', 'ends_at' => '2026-12-06 08:00:00']);
        $this->assertContains(self::SLOT, $this->slots());
        $this->start()->assertOk();
        $code = $this->code();

        config(['anis_booking.mode' => 'live']);
        $this->assertNotContains(self::SLOT, $this->slots());
        $this->postJson(route('booking.confirm'), ['code' => $code])->assertConflict()->assertJson(['reason' => 'journey']);
        $this->assertSame(1, Booking::query()->where('status', 'confirmed')->count());
        DB::table('bookings')->where('id', $real->id)->delete();
        $this->assertContains(self::SLOT, $this->slots());
    }

    public function test_expired_hold_cannot_be_confirmed_and_the_slot_can_be_chosen_again(): void
    {
        $this->open();
        $this->start();
        $code = $this->code();
        $this->travel(5)->minutes();
        $this->postJson(route('booking.confirm'), ['code' => $code])->assertConflict()->assertJson(['reason' => 'journey']);
        $this->assertContains(self::SLOT, $this->slots());
        $this->start()->assertOk()->assertJson(['code_sent' => true]);
    }

    public function test_resend_waits_a_minute_and_a_throttled_start_keeps_the_hold_and_code(): void
    {
        $this->open();
        $this->start();
        $code = $this->code();
        $this->postJson(route('booking.resend'))->assertOk()->assertJson(['code_sent' => false]);
        $this->start()->assertOk()->assertJson(['code_sent' => false]);
        $this->postJson(route('booking.confirm'), ['code' => $code])->assertOk();
    }

    public function test_resend_after_a_minute_sends_a_new_code_without_extending_the_hold(): void
    {
        $this->open();
        $this->start();
        $expires = Booking::query()->sole()->hold_expires_at;
        $this->travel(61)->seconds();
        $this->postJson(route('booking.resend'))->assertOk()->assertJson(['code_sent' => true]);
        $this->assertEquals($expires, Booking::query()->sole()->hold_expires_at);
        Notification::assertSentOnDemandTimes(BookingCodeNotification::class, 2);
    }

    public function test_own_slot_stays_visible_and_a_corrected_phone_moves_the_hold_without_extending_it(): void
    {
        $this->open();
        $this->start();
        $first = Booking::query()->sole();
        $this->travel(1)->minutes();
        $this->assertContains(self::SLOT, $this->slots());

        $this->start(['phone' => '0551234568'])->assertOk()->assertJson(['code_sent' => true, 'seconds_left' => 240]);
        $this->assertSame('expired', $first->fresh()->status);
        $this->assertSame(1, Booking::query()->where('status', 'held')->where('phone', '966551234568')->count());

        // Another visitor never sees it.
        $this->flushSession();
        $this->assertNotContains(self::SLOT, $this->slots());
    }

    public function test_failed_move_to_another_phone_and_slot_keeps_the_current_hold(): void
    {
        $this->open();
        $this->start();
        Booking::factory()->create(['service_id' => $this->service->id, 'reserved_provider_id' => $this->provider->id,
            'status' => 'confirmed', 'is_demo' => true, 'starts_at' => '2026-12-06 10:00:00', 'ends_at' => '2026-12-06 11:00:00']);
        $this->start(['phone' => '0551234568', 'starts_at' => '2026-12-06T10:00:00+00:00'])->assertConflict();
        $this->assertSame(1, Booking::query()->where('status', 'held')->where('phone', self::PHONE)->count());
        $this->postJson(route('booking.confirm'), ['code' => $this->code()])->assertOk();
    }

    public function test_locked_out_code_answers_too_many_requests(): void
    {
        $this->open();
        $this->start();
        foreach (range(1, 5) as $ignored) {
            $this->postJson(route('booking.confirm'), ['code' => 'wrong'])->assertUnprocessable();
        }
        $this->postJson(route('booking.confirm'), ['code' => $this->code()])->assertTooManyRequests()->assertJson(['reason' => 'throttle']);
        $this->assertSame('held', Booking::query()->sole()->status);
    }

    public function test_starts_are_limited_per_address_and_every_route_is_throttled(): void
    {
        $this->open();
        foreach (range(1, 10) as $ignored) {
            $this->start(['phone' => '0559999999'])->assertForbidden();
        }
        $this->start(['phone' => '0559999999'])->assertTooManyRequests();
        foreach (['booking.slots', 'booking.start', 'booking.resend', 'booking.confirm'] as $name) {
            $this->assertStringContainsString('throttle:booking', implode(' ', Route::getRoutes()->getByName($name)->gatherMiddleware()));
        }
    }

    public function test_unexpected_failure_answers_generically_and_logs_no_beneficiary_data(): void
    {
        $this->open();
        Log::spy();
        DB::listen(function ($query) {
            if (preg_match('/^insert into .bookings/', $query->sql)) {
                throw new \RuntimeException('private '.implode(',', $query->bindings));
            }
        });
        $this->start()->assertStatus(503)->assertJson(['reason' => 'unavailable'])->assertDontSee('private');
        Log::shouldHaveReceived('error')->withArgs(fn ($message, $context = []) => ! str_contains(json_encode([$message, $context]), 'private'));
    }

    public function test_invalid_slot_settings_answer_unavailable(): void
    {
        $this->open();
        config(['anis_booking.slot_interval' => 7]);
        $this->getJson(route('booking.slots', ['service' => $this->service->id]))->assertStatus(503)->assertJson(['reason' => 'unavailable']);
    }
}
