<?php

namespace Tests\Feature\Availability;

use App\AccountStatus;
use App\AuditAction;
use App\DeliveryMethod;
use App\Models\AuditLog;
use App\Models\AvailabilityBlock;
use App\Models\AvailabilityRule;
use App\Models\ServiceProvider;
use App\Models\User;
use App\Services\Availability\AvailabilityImpact;
use App\Services\Availability\AvailabilityRefused;
use App\Services\Availability\AvailabilityService;
use App\Services\Availability\ProvisionalAvailabilityImpact;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use RuntimeException;
use Tests\TestCase;

/**
 * AvailabilityService (ANIS-AVAILABILITY-001, simplified E1): weekly rules, leave,
 * general closures, effective availability, the impact check and the audit trail.
 * "Now" is Tuesday 2026-12-01 09:00 Riyadh (06:00 UTC); 2026-12-06 is a Sunday.
 */
class AvailabilityServiceTest extends TestCase
{
    use LazilyRefreshDatabase;

    private const SUNDAY = '2026-12-06';

    private User $admin;

    private ServiceProvider $provider;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-12-01 06:00:00', 'UTC'));
        $this->admin = User::factory()->admin()->create();
        $this->provider = ServiceProvider::factory()->create();
    }

    // --- Weekly rules ---------------------------------------------------------------------

    public function test_an_admin_creates_updates_and_deletes_a_rule_with_one_audit_entry_each(): void
    {
        $rule = $this->service()->createRule($this->admin, $this->provider, $this->rule());

        $this->assertSame('09:00', $rule->fresh()->startTime());
        $this->assertSame(DeliveryMethod::Remote, $rule->fresh()->delivery_method);
        $created = AuditLog::query()->sole();
        $this->assertSame(AuditAction::AvailabilityRuleCreated, $created->action);
        $this->assertSame($this->admin->id, $created->actor_id);
        $this->assertSame(['old' => null, 'new' => $this->provider->id], $created->changes['service_provider_id']);

        $this->service()->updateRule($this->admin, $rule, $this->rule(['end_time' => '14:00']));
        $updated = AuditLog::query()->latest('id')->first();
        $this->assertSame(AuditAction::AvailabilityRuleUpdated, $updated->action);
        $this->assertSame(['old' => '13:00', 'new' => '14:00'], $updated->changes['end_time']);
        $this->assertSame(['old' => $this->provider->id, 'new' => $this->provider->id], $updated->changes['service_provider_id'], 'The target provider is always named.');

        $this->service()->deleteRule($this->admin, $rule);
        $this->assertModelMissing($rule);
        $deleted = AuditLog::query()->latest('id')->first();
        $this->assertSame(AuditAction::AvailabilityRuleDeleted, $deleted->action);
        $this->assertSame(['old' => '09:00', 'new' => null], $deleted->changes['start_time']);
        $this->assertSame(3, AuditLog::query()->count());
    }

    public function test_an_edit_that_changes_nothing_writes_and_records_nothing(): void
    {
        $rule = $this->service()->createRule($this->admin, $this->provider, $this->rule());

        $this->service()->updateRule($this->admin, $rule, $this->rule());

        $this->assertSame(1, AuditLog::query()->count());
    }

    public function test_invalid_times_are_refused(): void
    {
        foreach ([['10:00', '10:00'], ['20:00', '02:00'], ['10:03', '11:00'], ['9:00', '10:00'], ['24:00', '23:00']] as [$start, $end]) {
            $this->assertRefused(fn () => $this->service()->createRule($this->admin, $this->provider, $this->rule(['start_time' => $start, 'end_time' => $end])));
        }

        $refused = $this->assertRefused(fn () => $this->service()->createRule($this->admin, $this->provider, $this->rule(['start_time' => '10:00', 'end_time' => '10:00'])));
        $this->assertSame(AvailabilityService::ERR_ORDER, $refused->errors['end_time']);
        $refused = $this->assertRefused(fn () => $this->service()->createRule($this->admin, $this->provider, $this->rule(['start_time' => '10:03', 'end_time' => '11:00'])));
        $this->assertSame(AvailabilityService::ERR_STEP, $refused->errors['start_time']);
        $this->assertSame(0, AvailabilityRule::query()->count());
    }

    public function test_overlapping_rules_are_refused_touching_ones_and_separate_ranges_are_not(): void
    {
        $this->service()->createRule($this->admin, $this->provider, $this->rule(['start_time' => '10:00', 'end_time' => '12:00']));

        $refused = $this->assertRefused(fn () => $this->service()->createRule($this->admin, $this->provider, $this->rule(['start_time' => '11:00', 'end_time' => '13:00'])));
        $this->assertSame(AvailabilityService::ERR_OVERLAP, $refused->errors['start_time']);

        $this->service()->createRule($this->admin, $this->provider, $this->rule(['start_time' => '12:00', 'end_time' => '14:00']));

        $limited = User::factory()->admin()->create();
        $other = ServiceProvider::factory()->create();
        $this->service()->createRule($limited, $other, $this->rule(['start_time' => '10:00', 'end_time' => '12:00', 'effective_to' => '2026-12-31']));
        $this->service()->createRule($limited, $other, $this->rule(['start_time' => '11:00', 'end_time' => '13:00', 'effective_from' => '2027-01-01']));

        $this->assertSame(4, AvailabilityRule::query()->count());
    }

    public function test_rules_overlap_whatever_their_methods(): void
    {
        config(['services_catalog.in_person_enabled' => true]);
        $this->service()->createRule($this->admin, $this->provider, $this->rule());

        $refused = $this->assertRefused(fn () => $this->service()->createRule($this->admin, $this->provider, $this->rule(['delivery_method' => 'in_person'])));
        $this->assertSame(AvailabilityService::ERR_OVERLAP, $refused->errors['start_time']);
    }

    public function test_an_update_does_not_collide_with_the_rule_itself(): void
    {
        $rule = $this->service()->createRule($this->admin, $this->provider, $this->rule());

        $this->service()->updateRule($this->admin, $rule, $this->rule(['start_time' => '10:00']));

        $this->assertSame('10:00', $rule->fresh()->startTime());
    }

    public function test_in_person_is_refused_while_disabled(): void
    {
        $refused = $this->assertRefused(fn () => $this->service()->createRule($this->admin, $this->provider, $this->rule(['delivery_method' => 'in_person'])));

        $this->assertSame(AvailabilityService::ERR_IN_PERSON, $refused->errors['delivery_method']);
    }

    public function test_the_effective_range_cannot_end_before_it_starts(): void
    {
        $refused = $this->assertRefused(fn () => $this->service()->createRule($this->admin, $this->provider, $this->rule(['effective_from' => '2026-12-10', 'effective_to' => '2026-12-09'])));

        $this->assertArrayHasKey('effective_to', $refused->errors);
    }

    // --- Leave and closures ---------------------------------------------------------------

    public function test_leave_keeps_no_reason_even_if_one_is_sent(): void
    {
        $block = $this->service()->createBlock($this->admin, $this->provider, ['start_date' => self::SUNDAY, 'end_date' => self::SUNDAY, 'reason' => 'سبب لا يجب أن يُحفظ هنا.']);

        $this->assertNull($block->fresh()->reason);
        $this->assertArrayNotHasKey('reason', AuditLog::query()->sole()->changes);
    }

    public function test_a_partial_leave_is_stored_as_utc_instants(): void
    {
        $block = $this->service()->createBlock($this->admin, $this->provider, ['shape' => 'partial', 'date' => self::SUNDAY, 'start_time' => '10:00', 'end_time' => '11:00']);

        $row = DB::table('availability_blocks')->find($block->id);
        $this->assertSame('2026-12-06 07:00:00', $row->starts_at);
        $this->assertSame('2026-12-06 08:00:00', $row->ends_at);
        $this->assertNull($row->start_date);
    }

    public function test_leave_is_limited_to_365_days_and_consecutive_leave_is_allowed(): void
    {
        $this->service()->createBlock($this->admin, $this->provider, ['start_date' => '2027-01-01', 'end_date' => '2027-12-31']);

        $refused = $this->assertRefused(fn () => $this->service()->createBlock($this->admin, $this->provider, ['start_date' => '2028-01-01', 'end_date' => '2028-12-31']));
        $this->assertSame(AvailabilityService::ERR_LEAVE_LENGTH, $refused->errors['end_date']);

        $this->service()->createBlock($this->admin, $this->provider, ['start_date' => '2028-01-01', 'end_date' => '2028-12-30']);
        $this->assertSame(2, AvailabilityBlock::query()->count());
    }

    public function test_a_period_that_has_ended_cannot_be_created_changed_or_deleted(): void
    {
        $this->assertRefused(fn () => $this->service()->createBlock($this->admin, $this->provider, ['start_date' => '2026-11-29', 'end_date' => '2026-11-30']));

        $block = $this->service()->createBlock($this->admin, $this->provider, ['shape' => 'partial', 'date' => '2026-12-01', 'start_time' => '09:30', 'end_time' => '10:00']);
        $this->travel(2)->hours();

        $refused = $this->assertRefused(fn () => $this->service()->updateBlock($this->admin, $block, ['shape' => 'partial', 'date' => '2026-12-01', 'start_time' => '09:30', 'end_time' => '12:00']));
        $this->assertSame(AvailabilityService::ERR_ENDED, $refused->errors['availability']);
        $this->assertRefused(fn () => $this->service()->deleteBlock($this->admin, $block));
        $this->assertModelExists($block);
    }

    public function test_a_period_that_has_started_keeps_its_start(): void
    {
        $block = $this->service()->createBlock($this->admin, $this->provider, ['start_date' => '2026-12-01', 'end_date' => '2026-12-03']);

        $refused = $this->assertRefused(fn () => $this->service()->updateBlock($this->admin, $block, ['start_date' => '2026-12-02', 'end_date' => '2026-12-03']));
        $this->assertSame(AvailabilityService::ERR_STARTED, $refused->errors['start_date']);

        $this->service()->updateBlock($this->admin, $block, ['start_date' => '2026-12-01', 'end_date' => '2026-12-05']);
        $this->assertSame('2026-12-05', $block->fresh()->end_date->format('Y-m-d'));
    }

    public function test_a_closure_needs_a_reason_of_ten_to_five_hundred_characters(): void
    {
        $refused = $this->assertRefused(fn () => $this->service()->createBlock($this->admin, null, ['start_date' => self::SUNDAY, 'end_date' => self::SUNDAY, 'reason' => str_repeat('ب', 9)]));
        $this->assertSame(AvailabilityService::ERR_REASON, $refused->errors['reason']);
        $this->assertRefused(fn () => $this->service()->createBlock($this->admin, null, ['start_date' => self::SUNDAY, 'end_date' => self::SUNDAY, 'reason' => str_repeat('ب', 501)]));

        $closure = $this->service()->createBlock($this->admin, null, ['start_date' => self::SUNDAY, 'end_date' => self::SUNDAY, 'reason' => str_repeat('ب', 10)]);

        $this->assertTrue($closure->isClosure());
        $this->assertSame(['old' => null, 'new' => str_repeat('ب', 10)], AuditLog::query()->sole()->changes['reason']);
    }

    // --- Effective availability -----------------------------------------------------------

    public function test_leave_cuts_the_weekly_rule(): void
    {
        $this->service()->createRule($this->admin, $this->provider, $this->rule(['start_time' => '09:00', 'end_time' => '13:00']));
        $this->service()->createBlock($this->admin, $this->provider, ['shape' => 'partial', 'date' => self::SUNDAY, 'start_time' => '10:00', 'end_time' => '11:00']);

        $this->assertSame([['09:00', '10:00'], ['11:00', '13:00']], $this->windows($this->provider, self::SUNDAY));
    }

    public function test_touching_rules_join_into_one_window(): void
    {
        $this->service()->createRule($this->admin, $this->provider, $this->rule(['start_time' => '09:00', 'end_time' => '10:00']));
        $this->service()->createRule($this->admin, $this->provider, $this->rule(['start_time' => '10:00', 'end_time' => '11:00']));

        $this->assertSame([['09:00', '11:00']], $this->windows($this->provider, self::SUNDAY));
    }

    public function test_a_one_day_rule_adds_an_extra_window_but_never_opens_a_closed_day(): void
    {
        $this->service()->createRule($this->admin, $this->provider, $this->rule(['weekday' => 1, 'effective_from' => '2026-12-07', 'effective_to' => '2026-12-07']));
        $this->assertSame([['09:00', '13:00']], $this->windows($this->provider, '2026-12-07'));
        $this->assertSame([], $this->windows($this->provider, '2026-12-14'), 'Only that day.');

        $this->service()->createBlock($this->admin, null, ['start_date' => '2026-12-07', 'end_date' => '2026-12-07', 'reason' => 'إغلاق عام للاختبار.']);

        $this->assertSame([], $this->windows($this->provider, '2026-12-07'));
    }

    public function test_a_general_closure_closes_every_provider_and_a_full_day_leave_the_whole_day(): void
    {
        $other = ServiceProvider::factory()->create();
        $this->service()->createRule($this->admin, $this->provider, $this->rule());
        $this->service()->createRule($this->admin, $other, $this->rule());
        $this->service()->createBlock($this->admin, null, ['shape' => 'partial', 'date' => self::SUNDAY, 'start_time' => '12:00', 'end_time' => '15:00', 'reason' => 'إغلاق جزئي للاختبار.']);

        $this->assertSame([['09:00', '12:00']], $this->windows($this->provider, self::SUNDAY));
        $this->assertSame([['09:00', '12:00']], $this->windows($other, self::SUNDAY));

        $this->service()->createBlock($this->admin, $other, ['start_date' => self::SUNDAY, 'end_date' => self::SUNDAY]);
        $this->assertSame([], $this->windows($other, self::SUNDAY));
        $this->assertSame([['09:00', '12:00']], $this->windows($this->provider, self::SUNDAY), 'Leave is the provider\'s only.');
    }

    public function test_deleting_a_closure_keeps_the_leave_of_the_same_day_and_back(): void
    {
        $closure = $this->service()->createBlock($this->admin, null, ['start_date' => self::SUNDAY, 'end_date' => self::SUNDAY, 'reason' => 'إغلاق عام للاختبار.']);
        $leave = $this->service()->createBlock($this->admin, $this->provider, ['start_date' => self::SUNDAY, 'end_date' => self::SUNDAY]);

        $this->service()->deleteBlock($this->admin, $closure);
        $this->assertModelExists($leave);

        $second = $this->service()->createBlock($this->admin, null, ['start_date' => self::SUNDAY, 'end_date' => self::SUNDAY, 'reason' => 'إغلاق عام للاختبار.']);
        $this->service()->deleteBlock($this->admin, $leave);
        $this->assertModelExists($second);
    }

    public function test_a_rule_applies_only_inside_its_range_and_only_for_its_method(): void
    {
        $this->service()->createRule($this->admin, $this->provider, $this->rule(['effective_from' => '2026-12-13']));

        $this->assertSame([], $this->windows($this->provider, self::SUNDAY));
        $this->assertSame([['09:00', '13:00']], $this->windows($this->provider, '2026-12-13'));
        $this->assertSame([], app(AvailabilityService::class)->effectiveWindows($this->provider->id, '2026-12-13', '2026-12-13', DeliveryMethod::InPerson));
    }

    // --- Permission, impact check, switch, audit -------------------------------------------

    public function test_only_an_active_administrator_may_write_and_it_is_checked_again_under_lock(): void
    {
        $guide = User::factory()->create();
        $refused = $this->assertRefused(fn () => $this->service()->createRule($guide, $this->provider, $this->rule()));
        $this->assertSame('لم تعد لديك صلاحية إدارة التوافر.', $refused->errors['availability']);

        $stale = User::query()->find($this->admin->id);
        User::query()->whereKey($this->admin->id)->update(['status' => AccountStatus::Suspended->value]);

        $this->assertRefused(fn () => $this->service()->createRule($stale, $this->provider, $this->rule()));
        $this->assertSame(0, AvailabilityRule::query()->count());
    }

    public function test_the_impact_check_runs_before_and_after_each_write_and_an_affected_booking_refuses_the_whole_change(): void
    {
        $impact = new class implements AvailabilityImpact
        {
            public int $calls = 0;

            public array $answer = [];

            public function affectedBookings(?int $providerId): array
            {
                $this->calls++;

                return $this->calls % 2 === 0 ? $this->answer : [];
            }

            public function isProvisional(): bool
            {
                return false;
            }
        };
        $this->app->instance(AvailabilityImpact::class, $impact);

        $rule = $this->service()->createRule($this->admin, $this->provider, $this->rule());
        $this->assertSame(2, $impact->calls);

        $impact->answer = [7 => 'ANS-0001', 9 => 'ANS-0002'];
        $refused = $this->assertRefused(fn () => $this->service()->updateRule($this->admin, $rule, $this->rule(['end_time' => '10:00'])));

        $this->assertSame(['ANS-0001', 'ANS-0002'], $refused->affected);
        $this->assertSame('13:00', $rule->fresh()->endTime(), 'Nothing was kept.');
        $this->assertSame(1, AuditLog::query()->count());
    }

    public function test_writes_are_refused_while_bookings_are_switched_on_with_the_provisional_check(): void
    {
        $this->app->bind(AvailabilityImpact::class, ProvisionalAvailabilityImpact::class);
        config(['anis_booking.mode' => 'demo']);

        $refused = $this->assertRefused(fn () => $this->service()->createRule($this->admin, $this->provider, $this->rule()));

        $this->assertSame(AvailabilityService::ERR_SUSPENDED, $refused->errors['availability']);
        $this->assertSame(0, AvailabilityRule::query()->count());
        $this->assertSame(0, AuditLog::query()->count());

        config(['anis_booking.mode' => 'off']);
        $this->service()->createRule($this->admin, $this->provider, $this->rule());
        $this->assertSame(1, AvailabilityRule::query()->count());
    }

    public function test_a_failed_audit_entry_rolls_the_write_back(): void
    {
        Event::listen('eloquent.creating: '.AuditLog::class, fn () => throw new RuntimeException('audit store unavailable'));

        try {
            $this->service()->createBlock($this->admin, null, ['start_date' => self::SUNDAY, 'end_date' => self::SUNDAY, 'reason' => 'إغلاق عام للاختبار.']);
            $this->fail('The failure was not raised.');
        } catch (RuntimeException) {
        }

        $this->assertSame(0, AvailabilityBlock::query()->count());
    }

    // --- Helpers ----------------------------------------------------------------------------

    private function service(): AvailabilityService
    {
        return $this->app->make(AvailabilityService::class);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function rule(array $overrides = []): array
    {
        return array_merge([
            'weekday' => 0,
            'start_time' => '09:00',
            'end_time' => '13:00',
            'delivery_method' => 'remote',
            'effective_from' => '2026-12-01',
            'effective_to' => null,
        ], $overrides);
    }

    /**
     * Effective windows of one local day as local "HH:MM" pairs.
     *
     * @return list<array{0: string, 1: string}>
     */
    private function windows(ServiceProvider $provider, string $date): array
    {
        return array_map(
            fn (array $window) => [$window[0]->setTimezone('Asia/Riyadh')->format('H:i'), $window[1]->setTimezone('Asia/Riyadh')->format('H:i')],
            app(AvailabilityService::class)->effectiveWindows($provider->id, $date, $date, DeliveryMethod::Remote),
        );
    }

    private function assertRefused(Closure $operation): AvailabilityRefused
    {
        try {
            $operation();
        } catch (AvailabilityRefused $refused) {
            return $refused;
        }

        $this->fail('The operation was not refused.');
    }
}
