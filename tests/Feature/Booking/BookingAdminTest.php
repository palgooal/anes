<?php

namespace Tests\Feature\Booking;

use App\AccountStatus;
use App\AuditAction;
use App\Models\AuditLog;
use App\Models\AvailabilityBlock;
use App\Models\AvailabilityRule;
use App\Models\Booking;
use App\Models\Service;
use App\Models\ServiceProvider;
use App\Models\User;
use App\Notifications\BookingConfirmationNotification;
use App\Services\Availability\AvailabilityImpact;
use App\Services\Availability\AvailabilityRefused;
use App\Services\Availability\AvailabilityService;
use App\Services\Availability\ProvisionalAvailabilityImpact;
use App\Services\Booking\BookingAdmin;
use App\Services\Booking\BookingRefused;
use App\Services\Booking\BookingService;
use App\Services\Catalog\ServiceManager;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Contracts\Notifications\Dispatcher;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

/**
 * E5: administration of bookings, the real impact check, providers' own availability,
 * proof of ownership and the gate. Sunday 2026-12-06 is a working day, 09:00-16:00
 * Riyadh (06:00-13:00 UTC).
 */
class BookingAdminTest extends TestCase
{
    use DatabaseMigrations;

    private const REASON = 'طلب المستفيد عبر واتساب';

    private User $admin;

    private Service $service;

    private ServiceProvider $first;

    private ServiceProvider $second;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-12-01 06:00:00', 'UTC'));
        Http::preventStrayRequests();
        Notification::fake();
        $this->admin = User::factory()->admin()->create();
        $this->service = Service::factory()->active()->create(['duration_minutes' => 60]);
        $this->first = $this->provider();
        $this->second = $this->provider();
    }

    private function provider(): ServiceProvider
    {
        $provider = ServiceProvider::factory()->create();
        $this->service->providers()->attach($provider);
        app(AvailabilityService::class)->createRule($this->admin, $provider, $this->rule());

        return $provider;
    }

    private function rule(array $extra = []): array
    {
        return $extra + ['weekday' => 0, 'start_time' => '09:00', 'end_time' => '16:00', 'delivery_method' => 'remote', 'effective_from' => '2026-12-01'];
    }

    private function booking(array $extra = [], string $time = '07:00'): Booking
    {
        $start = CarbonImmutable::parse('2026-12-06 '.$time, 'UTC');

        return Booking::factory()->create($extra + [
            'service_id' => $this->service->id, 'reserved_provider_id' => $this->first->id, 'status' => 'confirmed',
            'starts_at' => $start, 'ends_at' => $start->addHour(), 'duration_minutes' => 60,
            'reference' => 'ANS-'.strtoupper(fake()->unique()->lexify('????????')), 'confirmed_at' => now()->subDay(), 'confirmation_status' => 'failed',
        ]);
    }

    private function admin(): BookingAdmin
    {
        return app(BookingAdmin::class);
    }

    private function refuses(string $reason, Closure $action): void
    {
        $audit = AuditLog::query()->count();
        $before = Booking::query()->orderBy('id')->get()->map->getAttributes()->all();
        try {
            $action();
        } catch (BookingRefused $refused) {
            $this->assertSame($reason, $refused->reason);
            $this->assertEquals($before, Booking::query()->orderBy('id')->get()->map->getAttributes()->all());
            $this->assertSame($audit, AuditLog::query()->count());

            return;
        }
        $this->fail("Expected the refusal \"{$reason}\".");
    }

    private function actions(Booking $booking): array
    {
        return AuditLog::query()->where('subject_type', 'booking')->where('subject_id', $booking->id)->orderBy('id')->get()->map(fn ($log) => $log->action->value)->all();
    }

    // --- Assignment ---------------------------------------------------------------------------

    public function test_assignment_and_reassignment_move_the_capacity_and_are_recorded(): void
    {
        $booking = $this->booking();
        $this->admin()->assign($this->admin, $booking->id, $this->first->id);
        $this->assertNotNull($booking->fresh()->assigned_at);
        $this->admin()->assign($this->admin, $booking->id, $this->first->id);
        $this->admin()->assign($this->admin, $booking->id, $this->second->id);

        $this->assertSame($this->second->id, $booking->fresh()->reserved_provider_id);
        $this->assertSame(['booking.assigned', 'booking.reassigned'], $this->actions($booking));
        $this->assertSame(['assigned', 'reassigned'], DB::table('booking_events')->orderBy('id')->pluck('event')->all());
        $this->assertSame(['reserved_provider_id' => ['old' => $this->first->id, 'new' => $this->second->id]], AuditLog::query()->latest('id')->first()->changes);
        // The first provider's time is free again; the second one's is not.
        $other = $this->booking([], '07:30');
        $this->admin()->assign($this->admin, $other->id, $this->first->id);
        $this->refuses('provider', fn () => $this->admin()->assign($this->admin, $other->id, $this->second->id));
    }

    /** @return array<string, array{0: string}> */
    public static function unassignable(): array
    {
        return array_map(fn ($case) => [$case], array_combine($cases = ['suspended', 'role', 'eligibility', 'service', 'availability', 'leave', 'overlap', 'buffer', 'missing'], $cases));
    }

    #[DataProvider('unassignable')]
    public function test_every_assignment_condition_is_checked_under_lock(string $case): void
    {
        $booking = $this->booking();
        match ($case) {
            'suspended' => $this->second->user->forceFill(['status' => AccountStatus::Suspended])->save(),
            'role' => $this->second->user->forceFill(['role' => 'medical'])->save(),
            'eligibility' => $this->service->providers()->detach($this->second),
            'service' => $this->service->forceFill(['is_active' => false])->save(),
            'availability' => DB::table('availability_rules')->where('service_provider_id', $this->second->id)->update(['end_time' => '10:30:00']),
            'leave' => app(AvailabilityService::class)->createBlock($this->admin, $this->second, ['shape' => 'days', 'start_date' => '2026-12-06', 'end_date' => '2026-12-06']),
            'overlap' => $this->booking(['reserved_provider_id' => $this->second->id, 'status' => 'held', 'reference' => null], '07:30'),
            'buffer' => $this->booking(['reserved_provider_id' => $this->second->id], '08:05'),
            'missing' => null,
        };
        $this->assertNotContains($this->second->id, $case === 'missing' ? [] : $this->admin()->assignableProviders($booking->fresh())->modelKeys());
        $this->refuses('provider', fn () => $this->admin()->assign($this->admin, $booking->id, $case === 'missing' ? 999 : $this->second->id));
    }

    /** @return array<string, array{0: string, 1: bool}> */
    public static function kindsAndModes(): array
    {
        return ['real, off' => ['off', false], 'real, demo' => ['demo', false], 'real, live' => ['live', false],
            'demo, off' => ['off', true], 'demo, demo' => ['demo', true], 'demo, live' => ['live', true]];
    }

    #[DataProvider('kindsAndModes')]
    public function test_demo_and_real_bookings_never_block_each_other_whatever_the_mode(string $mode, bool $demo): void
    {
        config(['anis_booking.mode' => $mode]);
        $booking = $this->booking(['is_demo' => $demo]);
        foreach ([$this->first, $this->second] as $provider) {
            foreach (['07:00', '10:00'] as $time) {
                $this->booking(['reserved_provider_id' => $provider->id, 'is_demo' => ! $demo], $time);
            }
        }
        // The other kind is everywhere: nothing is hidden and nothing is refused.
        $this->assertContains($this->second->id, $this->admin()->assignableProviders($booking)->modelKeys());
        $this->assertContains('13:00', array_column($this->admin()->rescheduleSlots($booking, '2026-12-06'), 'time'));
        $this->admin()->assign($this->admin, $booking->id, $this->second->id);
        $this->admin()->reschedule($this->admin, $booking->id, CarbonImmutable::parse('2026-12-06 10:00', 'UTC'), true);

        // Its own kind blocks, in every mode.
        $other = $this->booking(['is_demo' => $demo], '10:30');
        $this->assertNotContains($this->second->id, $this->admin()->assignableProviders($other)->modelKeys());
        $this->refuses('provider', fn () => $this->admin()->assign($this->admin, $other->id, $this->second->id));
        $this->booking(['is_demo' => $demo], '12:00');
        $this->booking(['is_demo' => $demo, 'reserved_provider_id' => $this->second->id], '12:00');
        $this->assertNotContains('15:00', array_column($this->admin()->rescheduleSlots($other, '2026-12-06'), 'time'));
        $this->refuses('slot', fn () => $this->admin()->reschedule($this->admin, $other->id, CarbonImmutable::parse('2026-12-06 12:00', 'UTC')));
        $this->assertSame($demo, $booking->fresh()->is_demo);
    }

    /** @return array<string, array{0: Closure}> */
    public static function operations(): array
    {
        return [
            'assign' => [fn ($t, $u, $b) => $t->admin()->assign($u, $b->id, $t->second->id)],
            'reschedule' => [fn ($t, $u, $b) => $t->admin()->reschedule($u, $b->id, CarbonImmutable::parse('2026-12-06 10:00', 'UTC'))],
            'cancel' => [fn ($t, $u, $b) => $t->admin()->cancel($u, $b->id, self::REASON)],
            'close' => [fn ($t, $u, $b) => $t->admin()->close($u, $b->id, true)],
            'resend' => [fn ($t, $u, $b) => $t->admin()->resendConfirmation($u, $b->id)],
            'remind' => [fn ($t, $u, $b) => $t->admin()->markReminded($u, $b->id)],
        ];
    }

    #[DataProvider('operations')]
    public function test_every_operation_rechecks_the_administrator_and_the_status(Closure $operation): void
    {
        $booking = $this->booking();
        $stale = User::query()->find($this->admin->id);
        User::query()->whereKey($this->admin->id)->update(['status' => AccountStatus::Suspended->value]);
        $this->refuses('forbidden', fn () => $operation($this, $stale, $booking));
        $this->refuses('forbidden', fn () => $operation($this, $this->first->user, $booking));

        User::query()->whereKey($this->admin->id)->update(['status' => AccountStatus::Active->value]);
        foreach (['held', 'expired', 'cancelled', 'completed', 'no_show'] as $status) {
            $booking->forceFill(['status' => $status])->save();
            $this->refuses('status', fn () => $operation($this, $this->admin, $booking));
        }
        Notification::assertNothingSent();
    }

    #[DataProvider('operations')]
    public function test_a_failed_audit_entry_undoes_the_operation(Closure $operation): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-05 06:30:00', 'UTC'));
        $booking = $this->booking(['confirmed_at' => now()->subDays(3)]);
        if ($this->dataName() === 'close') {
            $this->travelTo(CarbonImmutable::parse('2026-12-06 07:30:00', 'UTC'));
        }
        $before = $booking->fresh()->getAttributes();
        AuditLog::creating(fn () => false);
        try {
            $operation($this, $this->admin, $booking);
            $this->fail('The operation must not survive a lost audit entry.');
        } catch (\LogicException) {
            $this->assertEquals($before, $booking->fresh()->getAttributes());
            $this->assertDatabaseCount('booking_events', 0);
            Notification::assertNothingSent();
        }
    }

    // --- Rescheduling and cancelling -------------------------------------------------------------

    public function test_rescheduling_keeps_the_reference_and_drops_or_keeps_the_assignment(): void
    {
        $booking = $this->booking(['assigned_at' => now(), 'reminded_at' => now()]);
        $this->admin()->reschedule($this->admin, $booking->id, CarbonImmutable::parse('2026-12-06 10:00', 'UTC'), true);
        $fresh = $booking->fresh();
        $this->assertSame([$booking->reference, '10:00', '11:00', $this->first->id], [$fresh->reference, $fresh->starts_at->format('H:i'), $fresh->ends_at->format('H:i'), $fresh->reserved_provider_id]);
        $this->assertNotNull($fresh->assigned_at);
        $this->assertNull($fresh->reminded_at, 'The new slot needs its own reminder.');

        $this->admin()->reschedule($this->admin, $booking->id, CarbonImmutable::parse('2026-12-06 08:00', 'UTC'));
        $this->assertNull($booking->fresh()->assigned_at);
        $this->assertSame(['booking.rescheduled', 'booking.rescheduled'], $this->actions($booking));
        Notification::assertNothingSent();
    }

    public function test_rescheduling_is_checked_like_a_new_booking(): void
    {
        $booking = $this->booking(['assigned_at' => now()]);
        $move = fn (string $at, bool $keep = false) => fn () => $this->admin()->reschedule($this->admin, $booking->id, CarbonImmutable::parse($at, 'UTC'), $keep);

        $this->refuses('slot', $move('2026-12-06 07:00'));            // the same slot
        $this->refuses('slot', $move('2026-12-06 07:10'));            // off the grid
        $this->refuses('slot', $move('2026-12-06 12:30'));            // ends after the window
        $this->refuses('slot', $move('2026-12-07 07:00'));            // no rule that day
        $this->refuses('slot', $move('2027-02-07 07:00'));            // after the horizon
        $this->booking([], '10:00');
        $this->refuses('provider', $move('2026-12-06 10:30', true));  // the kept provider is busy
        $this->booking(['reserved_provider_id' => $this->second->id], '10:00');
        $this->refuses('slot', $move('2026-12-06 10:30'));            // both are busy
        $move('2026-12-06 07:30', true)();                            // its own time never blocks it
        $this->assertSame('07:30', $booking->fresh()->starts_at->format('H:i'));
    }

    public function test_the_offered_slots_are_those_rescheduling_accepts(): void
    {
        $booking = $this->booking(['assigned_at' => now()]);
        $this->booking([], '10:00');
        $slots = collect($this->admin()->rescheduleSlots($booking, '2026-12-06'))->keyBy('time');
        $this->assertFalse($slots->has('10:00'), 'The current slot is not offered.');
        $this->assertTrue($slots['10:30']['keeps']);
        $this->assertFalse($slots['13:30']['keeps'], 'The other provider only.');
        $this->assertSame('2026-12-06T07:30:00+00:00', $slots['10:30']['starts_at']);
    }

    public function test_cancelling_needs_a_reason_and_frees_the_capacity_at_once(): void
    {
        config(['anis_booking.mode' => 'live', 'anis_booking.live_approved' => true]);
        $booking = $this->booking();
        $this->booking(['reserved_provider_id' => $this->second->id]);
        $slots = fn () => array_column(app(BookingService::class)->availableSlots($this->service->id, '2026-12-06', '2026-12-06'), 'local_start');
        $this->assertNotContains('2026-12-06 10:00', $slots());
        foreach ([null, '', 'قصير', str_repeat('س', 501)] as $reason) {
            $this->refuses('reason', fn () => $this->admin()->cancel($this->admin, $booking->id, $reason));
        }
        $this->admin()->cancel($this->admin, $booking->id, self::REASON);
        $this->assertContains('2026-12-06 10:00', $slots());
        $this->assertSame(self::REASON, AuditLog::query()->where('action', AuditAction::BookingCancelled)->sole()->reason);
        $this->assertSame(['booking.cancelled'], $this->actions($booking), 'No exception was needed.');
    }

    public function test_inside_24_hours_only_a_documented_exception_changes_a_booking(): void
    {
        $cancel = $this->booking();
        $move = $this->booking([], '09:00');
        $to = CarbonImmutable::parse('2026-12-06 11:00', 'UTC');
        // Exactly 24 hours before is not late; one second later is.
        $this->travelTo(CarbonImmutable::parse('2026-12-05 07:00:00', 'UTC'));
        $this->assertFalse($this->admin()->isLate($cancel));
        $this->travelTo(CarbonImmutable::parse('2026-12-05 09:00:01', 'UTC'));

        $this->refuses('exception', fn () => $this->admin()->cancel($this->admin, $cancel->id, self::REASON));
        $this->refuses('exception', fn () => $this->admin()->reschedule($this->admin, $move->id, $to, false, false, self::REASON));
        $this->refuses('reason', fn () => $this->admin()->cancel($this->admin, $cancel->id, '', true));
        $this->refuses('reason', fn () => $this->admin()->reschedule($this->admin, $move->id, $to, false, true));

        $this->admin()->cancel($this->admin, $cancel->id, self::REASON, true);
        $this->admin()->reschedule($this->admin, $move->id, $to, false, true, self::REASON);
        $this->assertSame(['booking.cancelled', 'booking.exception_24h'], $this->actions($cancel));
        $this->assertSame(['booking.rescheduled', 'booking.exception_24h'], $this->actions($move));
        $this->assertSame(2, AuditLog::query()->where('action', AuditAction::BookingException24h)->where('reason', self::REASON)->where('actor_id', $this->admin->id)->count());
    }

    public function test_the_outcome_is_recorded_by_hand_only_after_the_start(): void
    {
        $attended = $this->booking();
        $absent = $this->booking(['reserved_provider_id' => $this->second->id]);
        $this->travelTo(CarbonImmutable::parse('2026-12-06 06:59:59', 'UTC'));
        $this->refuses('not_started', fn () => $this->admin()->close($this->admin, $attended->id, true));
        $this->travelTo(CarbonImmutable::parse('2026-12-06 07:00:00', 'UTC'));
        $this->refuses('started', fn () => $this->admin()->cancel($this->admin, $attended->id, self::REASON, true));
        $this->refuses('started', fn () => $this->admin()->reschedule($this->admin, $attended->id, CarbonImmutable::parse('2026-12-06 12:00', 'UTC'), false, true, self::REASON));
        $this->refuses('started', fn () => $this->admin()->assign($this->admin, $attended->id, $this->second->id));
        $this->admin()->close($this->admin, $attended->id, true);
        $this->admin()->close($this->admin, $absent->id, false);
        $this->assertSame(['completed', 'no_show'], [$attended->fresh()->status, $absent->fresh()->status]);
        $this->assertSame([['booking.completed'], ['booking.no_show']], [$this->actions($attended), $this->actions($absent)]);
        $this->refuses('status', fn () => $this->admin()->close($this->admin, $attended->id, false));
    }

    // --- Confirmation and reminder -----------------------------------------------------------------

    public function test_resending_the_confirmation_is_limited_and_sent_outside_the_transaction(): void
    {
        $booking = $this->booking();
        $this->admin()->resendConfirmation($this->admin, $booking->id);
        Notification::assertSentOnDemandTimes(BookingConfirmationNotification::class, 1);
        $this->assertSame('sent', $booking->fresh()->confirmation_status);
        $this->assertSame(['booking.confirmation_resent'], $this->actions($booking));

        $this->travel(59)->seconds();
        $this->refuses('wait', fn () => $this->admin()->resendConfirmation($this->admin, $booking->id));
        $this->travel(2)->seconds();
        $this->mock(Dispatcher::class)->shouldReceive('send')->once()->andReturnUsing(function () {
            $this->assertSame(0, DB::transactionLevel());
            throw new RuntimeException('provider down');
        });
        $this->admin()->resendConfirmation($this->admin, $booking->id);
        $this->assertSame(['confirmed', 'uncertain'], [$booking->fresh()->status, $booking->fresh()->confirmation_status]);
    }

    public function test_a_resend_waits_after_the_automatic_notice_and_respects_the_demo_list(): void
    {
        $fresh = $this->booking(['confirmed_at' => now()->subSeconds(30), 'confirmation_status' => 'pending']);
        $this->refuses('wait', fn () => $this->admin()->resendConfirmation($this->admin, $fresh->id));
        $demo = $this->booking(['is_demo' => true, 'phone' => '966551234567']);
        $this->refuses('message', fn () => $this->admin()->resendConfirmation($this->admin, $demo->id));
        Notification::assertNothingSent();
        config(['anis_booking.mode' => 'demo', 'anis_booking.demo_phones' => ['966551234567']]);
        $this->admin()->resendConfirmation($this->admin, $demo->id);
        Notification::assertSentOnDemandTimes(BookingConfirmationNotification::class, 1);
    }

    public function test_a_reminder_is_recorded_once_for_tomorrow_only_and_sends_nothing(): void
    {
        $booking = $this->booking();
        $this->refuses('reminder', fn () => $this->admin()->markReminded($this->admin, $booking->id));
        $this->travelTo(CarbonImmutable::parse('2026-12-04 21:30:00', 'UTC')); // Riyadh: 2026-12-05 00:30
        $this->admin()->markReminded($this->admin, $booking->id);
        $this->admin()->markReminded($this->admin, $booking->id);
        $this->assertSame(['booking.reminded'], $this->actions($booking));

        $this->travelTo(CarbonImmutable::parse('2026-12-05 08:00:00', 'UTC'));
        foreach ([['confirmed_at' => now()], ['rescheduled_at' => now()]] as $late) {
            $near = $this->booking($late);
            $this->refuses('reminder', fn () => $this->admin()->markReminded($this->admin, $near->id));
        }
        Notification::assertNothingSent();
    }

    // --- Impact of availability changes -----------------------------------------------------------

    private function assertAffects(array $references, Closure $change): void
    {
        $before = [AvailabilityRule::query()->get()->toArray(), AvailabilityBlock::query()->get()->toArray(), AuditLog::query()->count()];
        try {
            $change();
        } catch (AvailabilityRefused $refused) {
            $this->assertSame($references, $refused->affected);
            $this->assertSame($before, [AvailabilityRule::query()->get()->toArray(), AvailabilityBlock::query()->get()->toArray(), AuditLog::query()->count()]);

            return;
        }
        $this->fail('The change was not refused.');
    }

    private function leave(ServiceProvider $provider, string $date = '2026-12-06', array $partial = []): Closure
    {
        return fn () => app(AvailabilityService::class)->createBlock($this->admin, $provider, $partial + ['shape' => 'days', 'start_date' => $date, 'end_date' => $date]);
    }

    private function closure(string $date = '2026-12-06'): Closure
    {
        return fn () => app(AvailabilityService::class)->createBlock($this->admin, null, ['shape' => 'days', 'start_date' => $date, 'end_date' => $date, 'reason' => 'إجازة رسمية عامة']);
    }

    public function test_every_kind_of_change_is_refused_when_it_takes_an_active_booking_out_of_availability(): void
    {
        $assigned = $this->booking(['assigned_at' => now(), 'reference' => 'ANS-AAAAAAAA']);
        $this->booking(['reference' => 'ANS-BBBBBBBB'], '09:00');
        $this->booking(['status' => 'held', 'reference' => null, 'hold_expires_at' => now()->addMinute()], '11:00');
        $service = app(AvailabilityService::class);
        $rule = AvailabilityRule::query()->where('service_provider_id', $this->first->id)->sole();
        $all = ['ANS-AAAAAAAA', 'ANS-BBBBBBBB', 'حجز مؤقت 2026-12-06 14:00'];

        $this->assertAffects($all, fn () => $service->deleteRule($this->admin, $rule));
        $this->assertAffects(['حجز مؤقت 2026-12-06 14:00'], fn () => $service->updateRule($this->admin, $rule, $this->rule(['end_time' => '14:30'])));
        $this->assertAffects($all, fn () => $service->updateRule($this->admin, $rule, $this->rule(['weekday' => 1])));
        $this->assertAffects($all, $this->leave($this->first));
        $this->assertAffects(['ANS-BBBBBBBB'], $this->leave($this->first, partial: ['shape' => 'partial', 'date' => '2026-12-06', 'start_time' => '12:30', 'end_time' => '12:45']));
        $this->assertAffects($all, $this->closure());

        // Handled by hand, then tried again (BKE-FR-22).
        $this->admin()->assign($this->admin, $assigned->id, $this->second->id);
        $this->admin()->cancel($this->admin, Booking::query()->where('reference', 'ANS-BBBBBBBB')->sole()->id, self::REASON);
        $this->travel(2)->minutes();
        $this->leave($this->first)();
        $this->assertAffects(['ANS-AAAAAAAA'], $this->closure());
        $this->assertSame('confirmed', $assigned->fresh()->status);
    }

    public function test_changes_that_affect_nobody_pass(): void
    {
        $this->booking();
        $this->booking(['status' => 'cancelled', 'reserved_provider_id' => $this->second->id]);
        $this->booking(['status' => 'held', 'reference' => null, 'reserved_provider_id' => $this->second->id, 'hold_expires_at' => now()]);
        $rule = AvailabilityRule::query()->where('service_provider_id', $this->first->id)->sole();
        app(AvailabilityService::class)->updateRule($this->admin, $rule, $this->rule(['start_time' => '10:00', 'end_time' => '11:00']));
        $this->leave($this->second)();
        $this->leave($this->first, '2026-12-13')();
        $this->closure('2026-12-14')();
        $this->leave($this->first, partial: ['shape' => 'partial', 'date' => '2026-12-06', 'start_time' => '11:00', 'end_time' => '12:00'])();
        // A past booking that was never closed no longer restricts anything.
        $this->travelTo(CarbonImmutable::parse('2026-12-06 08:00:00', 'UTC'));
        app(AvailabilityService::class)->deleteRule($this->admin, $rule->fresh());
        $this->assertDatabaseMissing('availability_rules', ['id' => $rule->id]);
    }

    public function test_demo_bookings_restrict_changes_in_demo_mode_only_and_real_ones_always(): void
    {
        $demo = $this->booking(['is_demo' => true, 'reference' => 'ANS-DDDDDDDD', 'reserved_provider_id' => $this->second->id]);
        $this->booking(['reference' => 'ANS-RRRRRRRR']);
        config(['anis_booking.mode' => 'demo']);
        $this->assertAffects(['ANS-DDDDDDDD (تجريبي)'], $this->leave($this->second));
        foreach (['off', 'demo', 'live'] as $mode) {
            config(['anis_booking.mode' => $mode]);
            $this->assertAffects(['ANS-RRRRRRRR'], $this->leave($this->first));
        }
        $this->leave($this->second)();
        $this->assertSame('confirmed', $demo->fresh()->status);
    }

    // --- A provider's own availability -------------------------------------------------------------

    public function test_a_provider_manages_only_their_own_availability(): void
    {
        $service = app(AvailabilityService::class);
        $guide = $this->first->user;
        $rule = $service->createRule($guide, $this->first, $this->rule(['weekday' => 1]));
        $rule = $service->updateRule($guide, $rule, $this->rule(['weekday' => 2]));
        $block = $service->createBlock($guide, $this->first, ['shape' => 'days', 'start_date' => '2026-12-20', 'end_date' => '2026-12-20']);
        $service->deleteBlock($guide, $block);
        $this->assertSame($guide->id, AuditLog::query()->latest('id')->first()->actor_id);

        $theirs = AvailabilityRule::query()->where('service_provider_id', $this->second->id)->sole();
        $leave = $service->createBlock($this->admin, $this->second, ['shape' => 'days', 'start_date' => '2026-12-20', 'end_date' => '2026-12-20']);
        $this->closure('2026-12-21')();
        $closed = AvailabilityBlock::query()->whereNull('service_provider_id')->sole();
        $attempts = [
            fn ($who) => $service->createRule($who, $this->second, $this->rule(['weekday' => 3])),
            fn ($who) => $service->updateRule($who, $theirs, $this->rule(['weekday' => 3])),
            fn ($who) => $service->deleteRule($who, $theirs),
            fn ($who) => $service->createBlock($who, $this->second, ['shape' => 'days', 'start_date' => '2026-12-22', 'end_date' => '2026-12-22']),
            fn ($who) => $service->updateBlock($who, $leave, ['shape' => 'days', 'start_date' => '2026-12-20', 'end_date' => '2026-12-21']),
            fn ($who) => $service->deleteBlock($who, $leave),
            fn ($who) => $service->createBlock($who, null, ['shape' => 'days', 'start_date' => '2026-12-22', 'end_date' => '2026-12-22', 'reason' => 'محاولة غير مسموحة']),
            fn ($who) => $service->updateBlock($who, $closed, ['shape' => 'days', 'start_date' => '2026-12-21', 'end_date' => '2026-12-22', 'reason' => 'محاولة غير مسموحة']),
            fn ($who) => $service->deleteBlock($who, $closed),
        ];
        foreach ($attempts as $attempt) {
            $this->assertAffects([], fn () => $attempt($guide));
        }
        // Suspended, or with a role that may not provide services (AVL-FR-03).
        foreach ([['status' => AccountStatus::Suspended->value], ['status' => AccountStatus::Active->value, 'role' => 'medical']] as $change) {
            User::query()->whereKey($guide->id)->update($change);
            $this->assertAffects([], fn () => $service->deleteRule($guide, $rule));
        }
    }

    public function test_the_impact_check_applies_to_the_provider_too(): void
    {
        $this->booking(['reference' => 'ANS-AAAAAAAA']);
        $rule = AvailabilityRule::query()->where('service_provider_id', $this->first->id)->sole();
        $this->assertAffects(['ANS-AAAAAAAA'], fn () => app(AvailabilityService::class)->deleteRule($this->first->user, $rule));
    }

    // --- Proof of ownership -----------------------------------------------------------------------

    public function test_a_booking_is_listed_only_for_the_account_that_proved_it(): void
    {
        $engine = app(BookingService::class);
        $owner = User::factory()->patient()->create(['phone' => '966551234567']);
        $booking = $this->booking(['phone' => '966551234567', 'reference' => 'ANS-AAAAAAAA']);
        $this->assertCount(0, $engine->ownedBy($owner), 'A matching phone alone shows nothing.');

        $stranger = User::factory()->patient()->create(['phone' => '966551234568']);
        $this->assertFalse($engine->claim($stranger, 'ANS-AAAAAAAA'));
        $this->assertFalse($engine->claim($owner, 'ANS-BBBBBBBB'));
        $this->assertTrue($engine->claim($owner, ' ans-aaaaaaaa '));
        $this->assertTrue($engine->claim($owner, 'ANS-AAAAAAAA'));
        $this->assertSame([$booking->id], $engine->ownedBy($owner)->modelKeys());
        $this->assertSame(1, DB::table('booking_events')->where('event', 'claimed')->count());

        // The number moves to someone else: neither the list nor a new claim follows it.
        $owner->forceFill(['phone' => '966551234569'])->save();
        $stranger->forceFill(['phone' => '966551234567'])->save();
        $this->assertFalse($engine->claim($stranger, 'ANS-AAAAAAAA'));
        $this->assertCount(0, $engine->ownedBy($stranger));
        $this->assertCount(1, $engine->ownedBy($owner));
    }

    public function test_ownership_never_crosses_modes_nor_accepts_staff_or_suspended_accounts(): void
    {
        $engine = app(BookingService::class);
        $owner = User::factory()->patient()->create(['phone' => '966551234567']);
        $this->booking(['phone' => '966551234567', 'reference' => 'ANS-AAAAAAAA', 'is_demo' => true]);
        $this->booking(['phone' => '966551234567', 'reference' => 'ANS-BBBBBBBB']);
        $this->assertFalse($engine->claim($owner, 'ANS-AAAAAAAA'));
        $this->assertTrue($engine->claim($owner, 'ANS-BBBBBBBB'));
        config(['anis_booking.mode' => 'demo']);
        $this->assertCount(0, $engine->ownedBy($owner));
        $this->assertTrue($engine->claim($owner, 'ANS-AAAAAAAA'));
        $this->assertSame(['ANS-AAAAAAAA'], $engine->ownedBy($owner)->pluck('reference')->all());

        $this->booking(['phone' => '966551234567', 'reference' => 'ANS-CCCCCCCC', 'is_demo' => true]);
        User::query()->whereKey($owner->id)->update(['status' => AccountStatus::Suspended->value]);
        $this->assertFalse($engine->claim($owner, 'ANS-CCCCCCCC'));
        $owner->forceFill(['phone' => '966551234560'])->save();
        $this->admin->forceFill(['phone' => '966551234567'])->save();
        $this->assertFalse($engine->claim($this->admin, 'ANS-CCCCCCCC'));
    }

    // --- The gate ---------------------------------------------------------------------------------

    /** @return array<string, array{0: string, 1: bool, 2: bool, 3: bool, 4: bool}> mode, real impact, review, approved, open */
    public static function gates(): array
    {
        return [
            'ready, off' => ['off', true, true, true, false], 'ready, demo' => ['demo', true, true, false, true],
            'ready, live, approved' => ['live', true, true, true, true], 'ready, live, not approved' => ['live', true, true, false, false],
            'provisional impact' => ['demo', false, true, true, false], 'no review path' => ['demo', true, false, true, false],
            'unknown mode' => ['on', true, true, true, false],
        ];
    }

    #[DataProvider('gates')]
    public function test_the_gate_opens_only_when_ready_enabled_and_approved(string $mode, bool $impact, bool $review, bool $approved, bool $open): void
    {
        config(['anis_booking.mode' => $mode, 'anis_booking.live_approved' => $approved]);
        if (! $impact) {
            $this->app->bind(AvailabilityImpact::class, ProvisionalAvailabilityImpact::class);
        }
        $engine = $review ? app(BookingService::class) : app(ClosedReviewBookingService::class);
        $gate = $engine->gate();
        $this->assertSame([$impact && $review, in_array($mode, ['demo', 'live'], true), $open], [$gate['ready'], $gate['enabled'], $gate['open']]);
        $this->assertSame($open ? $mode : null, $engine->openMode());
    }

    public function test_by_default_the_gate_is_closed_and_the_environment_cannot_approve_live(): void
    {
        $config = require config_path('anis_booking.php');
        $this->assertFalse($config['live_approved']);
        $this->assertStringContainsString("'live_approved' => false,", file_get_contents(config_path('anis_booking.php')));
        $this->assertNull(app(BookingService::class)->openMode());
        config(['anis_booking.mode' => 'live']);
        Log::spy();
        try {
            app(BookingService::class)->sendCode(1, '966551234567', str_repeat('a', 40));
            $this->fail('Live must stay closed.');
        } catch (BookingRefused $refused) {
            $this->assertSame('closed', $refused->reason);
        }
        Log::shouldHaveReceived('warning')->withArgs(fn ($message, $context) => str_contains($message, 'gate is closed') && $context['approved'] === false && count($context) === 4);
    }

    public function test_attention_lists_exactly_the_future_bookings_without_a_valid_provider_or_service(): void
    {
        $ok = $this->booking();
        $suspended = $this->booking(['reserved_provider_id' => $this->second->id]);
        $this->second->user->forceFill(['status' => AccountStatus::Suspended])->save();
        $third = $this->provider();
        $unlinked = $this->booking(['reserved_provider_id' => $third->id]);
        $this->service->providers()->detach($third);
        $this->booking(['reserved_provider_id' => $third->id, 'status' => 'cancelled']);
        $ids = fn () => Booking::query()->needsAttention(CarbonImmutable::now('UTC'))->orderBy('id')->pluck('id')->all();
        $this->assertSame([$suspended->id, $unlinked->id], $ids());
        $this->service->forceFill(['is_active' => false])->save();
        $this->assertSame([$ok->id, $suspended->id, $unlinked->id], $ids());
        // A session in progress stays listed until it ends (SCOPE-3.14).
        $this->travelTo(CarbonImmutable::parse('2026-12-06 07:59:59', 'UTC'));
        $this->assertSame([$ok->id, $suspended->id, $unlinked->id], $ids());
        $this->travelTo(CarbonImmutable::parse('2026-12-06 08:00:00', 'UTC'));
        $this->assertSame([], $ids());
        $this->assertSame('confirmed', $suspended->fresh()->status);
    }

    public function test_withdrawing_the_delivery_method_lists_its_bookings_and_leaves_only_cancelling(): void
    {
        config(['services_catalog.in_person_enabled' => true]); // otherwise the last method cannot be withdrawn
        $booking = $this->booking();
        $ids = fn () => Booking::query()->needsAttention(CarbonImmutable::now('UTC'))->pluck('id')->all();
        $this->assertSame([], $ids());
        $data = ['name' => $this->service->name, 'description' => 'وصف تشغيلي للخدمة', 'duration_minutes' => 60, 'supports_remote' => false, 'supports_in_person' => true];
        app(ServiceManager::class)->update($this->admin, $this->service, $data);
        $this->assertSame([$booking->id], $ids());
        $this->assertFalse($booking->fresh()->serviceAccepts());
        $this->assertSame('confirmed', $booking->fresh()->status, 'Nothing is cancelled on its own.');
        $this->refuses('provider', fn () => $this->admin()->assign($this->admin, $booking->id, $this->second->id));
        $this->refuses('slot', fn () => $this->admin()->reschedule($this->admin, $booking->id, CarbonImmutable::parse('2026-12-06 10:00', 'UTC')));
        app(ServiceManager::class)->update($this->admin, $this->service->fresh(), ['supports_remote' => true] + $data);
        $this->assertSame([], $ids());
    }

    public function test_a_booking_already_outside_availability_does_not_refuse_unrelated_changes(): void
    {
        $service = app(AvailabilityService::class);
        $this->booking(['reference' => 'ANS-AAAAAAAA']);
        $this->booking(['reference' => 'ANS-BBBBBBBB'], '11:00');
        $rule = AvailabilityRule::query()->where('service_provider_id', $this->first->id)->sole();
        // Outside through something other than an availability write.
        DB::table('availability_rules')->where('id', $rule->id)->update(['start_time' => '11:00:00']);

        $extra = $service->createRule($this->admin, $this->first, $this->rule(['weekday' => 1]));
        $service->updateRule($this->admin, $extra, $this->rule(['weekday' => 2]));
        $service->deleteRule($this->admin, $extra->fresh());
        $leave = $service->createBlock($this->first->user, $this->first, ['shape' => 'days', 'start_date' => '2026-12-13', 'end_date' => '2026-12-13']);
        $service->updateBlock($this->first->user, $leave, ['shape' => 'days', 'start_date' => '2026-12-13', 'end_date' => '2026-12-14']);
        $service->deleteBlock($this->first->user, $leave->fresh());
        $this->closure('2026-12-20')();
        $service->updateRule($this->admin, $rule->fresh(), $this->rule(['start_time' => '12:00']));

        // What is still inside stays protected, and only it is named.
        $this->assertAffects(['ANS-BBBBBBBB'], fn () => $service->deleteRule($this->admin, $rule->fresh()));
        $this->assertAffects(['ANS-BBBBBBBB'], $this->leave($this->first));
        $this->assertAffects(['ANS-BBBBBBBB'], $this->closure());
        // Repaired, it is protected again.
        $service->updateRule($this->admin, $rule->fresh(), $this->rule());
        $this->assertAffects(['ANS-AAAAAAAA', 'ANS-BBBBBBBB'], $this->leave($this->first));
    }

    public function test_two_holds_with_the_same_label_are_told_apart(): void
    {
        foreach ([$this->first, $this->second] as $provider) {
            $this->booking(['status' => 'held', 'reference' => null, 'hold_expires_at' => now()->addMinutes(5), 'reserved_provider_id' => $provider->id]);
        }
        DB::table('availability_rules')->where('service_provider_id', $this->first->id)->update(['start_time' => '11:00:00']);
        $this->assertAffects(['حجز مؤقت 2026-12-06 10:00'], $this->closure());
    }

    public function test_a_demo_booking_left_outside_in_another_mode_does_not_block_later_changes(): void
    {
        $this->booking(['is_demo' => true, 'reference' => 'ANS-DDDDDDDD']);
        $this->leave($this->first)();
        config(['anis_booking.mode' => 'demo']);
        $this->leave($this->first, '2026-12-13')();
        $this->assertSame(2, AvailabilityBlock::query()->count());
    }

    /** @return array<string, array{0: string, 1: bool, 2: bool, 3: bool}> mode, demo booking, listed number, allowed */
    public static function messages(): array
    {
        return [
            'real, off' => ['off', false, false, true], 'real, live' => ['live', false, false, true],
            'real, demo' => ['demo', false, false, false], 'real, demo, listed number' => ['demo', false, true, false],
            'demo, demo, listed' => ['demo', true, true, true], 'demo, demo, unlisted' => ['demo', true, false, false],
            'demo, off, listed' => ['off', true, true, false], 'demo, live, listed' => ['live', true, true, false],
        ];
    }

    #[DataProvider('messages')]
    public function test_the_administration_messages_only_what_the_mode_allows(string $mode, bool $demo, bool $listed, bool $allowed): void
    {
        config(['anis_booking.mode' => $mode, 'anis_booking.demo_phones' => $listed ? ['966551234567'] : ['966551234568']]);
        $this->travelTo(CarbonImmutable::parse('2026-12-05 06:00:00', 'UTC'));
        $booking = $this->booking(['is_demo' => $demo, 'phone' => '966551234567', 'confirmed_at' => now()->subDays(3)]);
        foreach ([fn () => $this->admin()->resendConfirmation($this->admin, $booking->id), fn () => $this->admin()->markReminded($this->admin, $booking->id)] as $operation) {
            $allowed ? $operation() : $this->refuses('message', $operation);
        }
        Notification::assertCount($allowed ? 1 : 0);
        $this->assertSame($allowed, $booking->fresh()->reminded_at !== null);
    }

    public function test_no_beneficiary_field_reaches_the_audit_log_or_the_events(): void
    {
        $booking = $this->booking(['name' => 'اسم-سري', 'city' => 'مدينة-سرية', 'email' => 'secret@example.test', 'phone' => '966559998887']);
        $this->admin()->assign($this->admin, $booking->id, $this->first->id);
        $this->admin()->reschedule($this->admin, $booking->id, CarbonImmutable::parse('2026-12-06 10:00', 'UTC'));
        $this->admin()->cancel($this->admin, $booking->id, self::REASON);
        $stored = json_encode([DB::table('audit_logs')->get(), DB::table('booking_events')->get()], JSON_UNESCAPED_UNICODE);
        foreach (['اسم-سري', 'مدينة-سرية', 'secret@example.test', '966559998887'] as $value) {
            $this->assertStringNotContainsString($value, $stored);
        }
    }
}

class ClosedReviewBookingService extends BookingService
{
    protected function reviewPathReady(): bool
    {
        return false;
    }
}
