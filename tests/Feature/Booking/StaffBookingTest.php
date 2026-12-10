<?php

namespace Tests\Feature\Booking;

use App\AuditAction;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\Service;
use App\Models\ServiceProvider;
use App\Models\User;
use App\Notifications\BookingConfirmationNotification;
use App\Services\Availability\AvailabilityService;
use App\Services\Booking\BookingAdmin;
use App\Services\Booking\BookingRefused;
use App\Services\Booking\BookingService;
use App\UserRole;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Contracts\Notifications\Dispatcher;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\Support\RemovesRowsBlockingRollback;
use Tests\TestCase;

/**
 * A booking the administrator enters for a beneficiary (MB-D1 to D8): the website's gate,
 * slots and locks, no code, an audited attestation, an optional email. Tuesday 2026-12-01
 * 06:00 UTC is 09:00 in Riyadh; Sunday 2026-12-06 is a working day, 09:00-16:00 Riyadh.
 */
class StaffBookingTest extends TestCase
{
    use DatabaseMigrations;
    use RemovesRowsBlockingRollback;

    private const PHONE = '966551234567';

    private User $admin;

    private Service $service;

    private ServiceProvider $provider;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-12-01 06:00:00', 'UTC'));
        Http::preventStrayRequests();
        Notification::fake();
        config(['anis_booking.live_approved' => true, 'anis_booking.mode' => 'demo', 'anis_booking.demo_phones' => [self::PHONE]]);
        $this->admin = User::factory()->admin()->create();
        $this->service = Service::factory()->active()->create(['duration_minutes' => 60]);
        $this->provider = ServiceProvider::factory()->create();
        $this->service->providers()->attach($this->provider);
        foreach ([0, 2] as $weekday) {
            app(AvailabilityService::class)->createRule($this->admin, $this->provider, [
                'weekday' => $weekday, 'start_time' => '09:00', 'end_time' => '16:00', 'delivery_method' => 'remote', 'effective_from' => '2026-12-01',
            ]);
        }
    }

    private function data(array $extra = []): array
    {
        return $extra + ['name' => 'اسم تجريبي', 'email' => '', 'phone' => '0551234567',
            'city' => 'الرياض', 'hospital' => 'مستشفى تجريبي', 'age' => 70, 'gender' => 'male'];
    }

    private function create(array $data = [], string $at = '2026-12-06 07:00', bool $attested = true, ?User $actor = null): Booking
    {
        return app(BookingAdmin::class)->createForBeneficiary($actor ?? $this->admin, $this->service->id,
            CarbonImmutable::parse($at, 'UTC'), $this->data($data), $attested);
    }

    private function refuses(string $reason, Closure $action): void
    {
        $bookings = Booking::query()->count();
        $audit = AuditLog::query()->count();
        try {
            $action();
        } catch (BookingRefused $refused) {
            $this->assertSame($reason, $refused->reason);
            $this->assertSame($bookings, Booking::query()->count());
            $this->assertSame($audit, AuditLog::query()->count());

            return;
        }
        $this->fail("Expected the refusal \"{$reason}\".");
    }

    public function test_the_administrator_enters_a_confirmed_booking_awaiting_assignment_without_any_code(): void
    {
        $booking = $this->create()->fresh();

        $this->assertSame(['confirmed', true, self::PHONE, $this->provider->id], [$booking->status, $booking->is_demo, $booking->phone, $booking->reserved_provider_id]);
        $this->assertMatchesRegularExpression('/^ANS-[2-9A-HJKMNP-Z]{8}$/', $booking->reference);
        $this->assertNull($booking->assigned_at);
        $this->assertTrue(Booking::query()->awaitingAssignment(CarbonImmutable::now('UTC'))->whereKey($booking->id)->exists());
        // The attestation is not an electronic verification: no code, no verified phone.
        $this->assertNull($booking->phone_verified_at);
        $this->assertNull($booking->otp_hash);
        $this->assertNull($booking->otp_sent_at);
        $this->assertNull($booking->otp_consumed_at);
        $this->assertSame(['created_by_staff', 'confirmed', 'confirmation_sent'], DB::table('booking_events')->orderBy('id')->pluck('event')->all());

        $entry = AuditLog::query()->where('subject_type', 'booking')->sole();
        $this->assertSame([AuditAction::BookingCreatedByStaff, $this->admin->id, $booking->id, null],
            [$entry->action, $entry->actor_id, $entry->subject_id, $entry->reason]);
        $this->assertSame([
            'status' => ['old' => null, 'new' => 'confirmed'],
            'source' => ['old' => null, 'new' => 'staff'],
            'identity_attested' => ['old' => null, 'new' => true],
        ], $entry->changes);

        Notification::assertSentOnDemandTimes(BookingConfirmationNotification::class, 1);
        $this->assertSame('sent', $booking->confirmation_status);
    }

    public function test_the_email_is_optional_for_the_administrator_only(): void
    {
        $this->assertNull($this->create()->fresh()->email);
        $this->assertSame('person@example.test', $this->create(['email' => 'person@example.test'], '2026-12-06 09:00')->fresh()->email);
        $this->refuses('input', fn () => $this->create(['email' => 'not-an-email'], '2026-12-06 11:00'));

        // The website still requires it (BKE-BR-06).
        $this->refuses('input', fn () => app(BookingService::class)->hold($this->service->id, CarbonImmutable::parse('2026-12-06 11:00', 'UTC'),
            $this->data(), str_repeat('j', 40)));
    }

    public function test_nothing_is_written_without_the_attestation(): void
    {
        $this->refuses('attestation', fn () => $this->create(attested: false));
    }

    public function test_only_an_active_administrator_enters_a_booking(): void
    {
        $this->refuses('forbidden', fn () => $this->create(actor: $this->provider->user));
        $this->refuses('forbidden', fn () => $this->create(actor: User::factory()->role(UserRole::Admin)->suspended()->create()));
    }

    public function test_the_booking_gate_and_the_demo_list_apply(): void
    {
        $this->refuses('closed', fn () => $this->create(['phone' => '0551234568']));

        config(['anis_booking.mode' => 'off']);
        $this->refuses('closed', fn () => $this->create());

        config(['anis_booking.mode' => 'live', 'anis_booking.live_approved' => false]);
        $this->refuses('closed', fn () => $this->create());

        config(['anis_booking.live_approved' => true]);
        $this->assertFalse($this->create(['phone' => '0551234568'])->fresh()->is_demo);
    }

    public function test_the_lead_time_the_horizon_and_occupied_capacity_are_refused(): void
    {
        // 4 hours: 08:00 UTC is too soon today, 10:00 UTC is not.
        $this->refuses('slot', fn () => $this->create([], '2026-12-01 08:00'));
        $this->assertSame('confirmed', $this->create([], '2026-12-01 10:00')->status);
        // 30 days: Sunday 2027-01-03 is beyond the horizon.
        $this->refuses('slot', fn () => $this->create([], '2027-01-03 07:00'));
        // Not a slot of the grid.
        $this->refuses('slot', fn () => $this->create([], '2026-12-06 07:10'));

        // A website hold and a confirmed booking both occupy the only provider.
        app(BookingService::class)->hold($this->service->id, CarbonImmutable::parse('2026-12-06 07:00', 'UTC'),
            $this->data(['email' => 'person@example.test']), str_repeat('j', 40));
        $this->refuses('slot', fn () => $this->create([], '2026-12-06 07:00'));
        $this->create([], '2026-12-06 09:00');
        $this->refuses('slot', fn () => $this->create([], '2026-12-06 09:30'));

        $this->service->forceFill(['is_active' => false])->save();
        $this->refuses('slot', fn () => $this->create([], '2026-12-06 11:00'));
    }

    public function test_demo_and_real_bookings_do_not_block_each_other(): void
    {
        Booking::factory()->create([
            'service_id' => $this->service->id, 'reserved_provider_id' => $this->provider->id, 'status' => 'confirmed', 'is_demo' => false,
            'starts_at' => '2026-12-06 07:00:00', 'ends_at' => '2026-12-06 08:00:00', 'duration_minutes' => 60,
            'reference' => 'ANS-AAAAAAAA', 'confirmed_at' => now(),
        ]);

        $this->assertTrue($this->create()->fresh()->is_demo);
    }

    public function test_a_failed_notice_keeps_the_booking_confirmed(): void
    {
        $this->mock(Dispatcher::class)->shouldReceive('send')->once()->andReturnUsing(function () {
            $this->assertSame(0, DB::transactionLevel());
            throw new RuntimeException('provider down');
        });

        $booking = $this->create()->fresh();

        $this->assertSame(['confirmed', 'uncertain'], [$booking->status, $booking->confirmation_status]);
    }

    public function test_the_booking_continues_through_the_existing_assignment_and_ownership_flows(): void
    {
        $booking = $this->create();

        app(BookingAdmin::class)->assign($this->admin, $booking->id, $this->provider->id);
        $this->assertNotNull($booking->fresh()->assigned_at);

        $patient = User::factory()->patient()->create(['phone' => self::PHONE]);
        $this->assertTrue(app(BookingService::class)->claim($patient, $booking->reference));
        $this->assertSame($patient->id, $booking->fresh()->user_id);
    }

    /** Whether the email migration is recorded as run, and whether the column accepts null. */
    private function emailMigrationState(): array
    {
        return [
            DB::table('migrations')->where('migration', '2026_12_02_195650_make_email_optional_on_bookings_table')->exists(),
            collect(Schema::getColumns('bookings'))->firstWhere('name', 'email')['nullable'],
        ];
    }

    public function test_a_rollback_is_refused_before_any_change_while_a_booking_has_no_email(): void
    {
        $booking = $this->create();

        try {
            $this->artisan('migrate:rollback', ['--path' => ['database/migrations/2026_12_02_195650_make_email_optional_on_bookings_table.php', 'database/migrations/2026_12_02_224021_create_session_results_tables.php', 'database/migrations/2026_12_03_214840_create_booking_meeting_links_table.php']]);
            $this->fail('The rollback must be refused.');
        } catch (RuntimeException $refused) {
            $this->assertStringContainsString('Rollback refused', $refused->getMessage());
        }

        // Still recorded as run, and the schema still matches it.
        $this->assertSame([true, true], $this->emailMigrationState());
        $this->assertNull($booking->fresh()->email);
        $this->assertSame(1, Booking::query()->count());
    }

    public function test_a_rollback_without_such_bookings_restores_the_column_and_the_record(): void
    {
        $booking = $this->create(['email' => 'person@example.test']);

        $this->artisan('migrate:rollback', ['--path' => ['database/migrations/2026_12_02_195650_make_email_optional_on_bookings_table.php', 'database/migrations/2026_12_02_224021_create_session_results_tables.php', 'database/migrations/2026_12_03_214840_create_booking_meeting_links_table.php']])->assertSuccessful();
        $this->assertSame([false, false], $this->emailMigrationState());

        $this->artisan('migrate')->assertSuccessful();
        $this->assertSame([true, true], $this->emailMigrationState());
        $this->assertSame('person@example.test', $booking->fresh()->email);
    }

    public function test_my_bookings_keeps_its_proof_of_ownership_for_an_administrator_booking(): void
    {
        $booking = $this->create();
        $engine = app(BookingService::class);

        // The attestation proves nothing to "my bookings": a matching phone proven at
        // sign-in and the reference are still both required.
        $this->assertFalse($engine->claim(User::factory()->patient()->create(['phone' => '966551234568']), $booking->reference));
        $this->assertFalse($engine->claim($this->admin, $booking->reference));
        $owner = User::factory()->patient()->create(['phone' => self::PHONE]);
        $this->assertFalse($engine->claim($owner, 'ANS-AAAAAAAA'));
        $this->assertNull($booking->fresh()->user_id);

        $this->assertTrue($engine->claim($owner, $booking->reference));
        $this->assertFalse($engine->claim(User::factory()->companion()->create(['phone' => null]), $booking->reference));
        $fresh = $booking->fresh();
        $this->assertSame($owner->id, $fresh->user_id);
        // Claiming records ownership only, never a verification of the booking's phone.
        $this->assertNull($fresh->phone_verified_at);
    }
}
