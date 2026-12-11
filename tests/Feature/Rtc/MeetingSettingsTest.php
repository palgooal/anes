<?php

namespace Tests\Feature\Rtc;

use App\AuditAction;
use App\MeetingChannel;
use App\Models\AuditLog;
use App\Models\RtcSetting;
use App\Models\User;
use App\UserRole;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Testing\TestResponse;
use PDOException;
use RuntimeException;
use Tests\Support\RemovesRowsBlockingRollback;
use Tests\TestCase;

/**
 * R12, the central default meeting channel (VER-BE-27 to 30, RTC05-V01 and V03).
 */
class MeetingSettingsTest extends TestCase
{
    use DatabaseMigrations;
    use RemovesRowsBlockingRollback;

    private const REASON = 'Pilot of integrated meetings approved';

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->admin()->create(['name' => 'Admin One']);
    }

    private function putSetting(array $body, ?User $user = null): TestResponse
    {
        return $this->actingAs($user ?? $this->admin)->putJson(route('staff.settings.meetings.update'), $body);
    }

    private function change(string $to, string $expected, ?User $user = null): TestResponse
    {
        return $this->putSetting(['default_channel' => $to, 'expected_current' => $expected, 'reason' => self::REASON], $user);
    }

    private function auditCount(): int
    {
        return AuditLog::query()->where('action', AuditAction::MeetingChannelChanged)->count();
    }

    public function test_only_an_active_administrator_reaches_the_setting(): void
    {
        $refused = [
            User::factory()->role(UserRole::Guide)->create(),
            User::factory()->patient()->create(),
            User::factory()->admin()->suspended()->create(),
        ];
        foreach ($refused as $user) {
            $this->actingAs($user)->getJson(route('staff.settings.meetings'))->assertForbidden();
            $this->change('rtc', 'link', $user)->assertForbidden();
        }
        auth()->logout();
        $this->getJson(route('staff.settings.meetings'))->assertUnauthorized();

        $this->assertSame(['link'], DB::table('rtc_settings')->pluck('default_channel')->all());
        $this->assertSame(0, $this->auditCount());
    }

    public function test_the_state_shows_the_switch_read_only_and_holds_no_secret(): void
    {
        $response = $this->actingAs($this->admin)->getJson(route('staff.settings.meetings'))->assertOk()
            ->assertJson(['technical_switch' => 'off', 'default_channel' => 'link', 'effective_default' => 'link', 'history' => []]);

        $this->assertSame(['technical_switch', 'default_channel', 'effective_default', 'changed_at', 'history', 'server_time'], array_keys($response->json()));
        $this->assertDoesNotMatchRegularExpression('/livekit|secret|api[_-]?key|wss?:|https?:/i', $response->getContent());
    }

    public function test_a_change_writes_the_row_and_exactly_one_audit_entry_with_its_reason(): void
    {
        config(['anis_rtc.enabled' => true]);

        $response = $this->change('rtc', 'link')->assertOk()->assertJson(['default_channel' => 'rtc', 'effective_default' => 'rtc']);
        $this->assertSame(['default_channel', 'effective_default', 'server_time'], array_keys($response->json()));

        $this->assertSame(['rtc'], DB::table('rtc_settings')->pluck('default_channel')->all());
        $entry = AuditLog::query()->where('action', AuditAction::MeetingChannelChanged)->sole();
        $this->assertSame([$this->admin->id, 'rtc_settings', ['default_channel' => ['old' => 'link', 'new' => 'rtc']], self::REASON],
            [$entry->actor_id, $entry->subject_type->value, $entry->changes, $entry->reason]);
        $this->assertSame((string) DB::table('rtc_settings')->value('updated_at'), $entry->getRawOriginal('created_at'));

        $this->actingAs($this->admin)->getJson(route('staff.settings.meetings'))->assertOk()
            ->assertJsonPath('history.0', ['at' => $entry->created_at->utc()->toIso8601ZuluString(), 'actor' => 'Admin One', 'from' => 'link', 'to' => 'rtc', 'reason' => self::REASON]);
    }

    public function test_a_no_op_writes_nothing(): void
    {
        $before = DB::table('rtc_settings')->value('updated_at');

        $this->change('link', 'link')->assertOk()->assertJson(['default_channel' => 'link', 'notice' => 'unchanged']);

        $this->assertSame($before, DB::table('rtc_settings')->value('updated_at'));
        $this->assertSame(0, $this->auditCount());
    }

    public function test_saving_rtc_while_the_switch_is_off_keeps_the_effective_default_on_link(): void
    {
        $this->change('rtc', 'link')->assertOk()->assertJson(['default_channel' => 'rtc', 'effective_default' => 'link', 'notice' => 'switch_off']);

        $this->actingAs($this->admin)->getJson(route('staff.settings.meetings'))->assertJson(['technical_switch' => 'off', 'default_channel' => 'rtc', 'effective_default' => 'link']);
    }

    public function test_a_second_administrator_with_a_stale_value_gets_409_and_nothing_is_written(): void
    {
        $other = User::factory()->admin()->create();
        $this->change('rtc', 'link')->assertOk();

        // The other administrator still saw "link". Without the comparison under the lock this
        // request would succeed or answer "unchanged".
        $this->change('rtc', 'link', $other)->assertStatus(409)->assertJson(['error' => 'stale', 'default_channel' => 'rtc']);
        $this->change('link', 'link', $other)->assertStatus(409)->assertJson(['error' => 'stale', 'default_channel' => 'rtc']);

        $this->assertSame(['rtc'], DB::table('rtc_settings')->pluck('default_channel')->all());
        $this->assertSame(1, $this->auditCount());
    }

    public function test_invalid_input_is_refused_with_422_and_writes_nothing(): void
    {
        foreach ([
            ['default_channel' => 'rtc', 'expected_current' => 'link'],
            ['default_channel' => 'rtc', 'expected_current' => 'link', 'reason' => 'short'],
            ['default_channel' => 'zoom', 'expected_current' => 'link', 'reason' => self::REASON],
            ['default_channel' => 'rtc', 'expected_current' => 'none', 'reason' => self::REASON],
            ['default_channel' => ['rtc'], 'expected_current' => 'link', 'reason' => self::REASON],
        ] as $body) {
            $this->putSetting($body)->assertStatus(422)->assertJson(['error' => 'invalid']);
        }

        $this->assertSame(['link'], DB::table('rtc_settings')->pluck('default_channel')->all());
        $this->assertSame(0, $this->auditCount());
    }

    public function test_an_unreadable_row_is_reported_and_refuses_changes_with_503(): void
    {
        foreach ([fn () => DB::table('rtc_settings')->update(['default_channel' => 'zoom']), fn () => DB::table('rtc_settings')->delete()] as $break) {
            $break();

            $this->actingAs($this->admin)->getJson(route('staff.settings.meetings'))->assertOk()
                ->assertJson(['default_channel' => null, 'effective_default' => 'link', 'changed_at' => null, 'error' => 'setting_unavailable']);
            $this->change('rtc', 'link')->assertStatus(503)->assertJson(['error' => 'setting_unavailable']);
            $this->assertSame(0, $this->auditCount());
        }
    }

    public function test_a_failure_after_the_update_rolls_back_the_row_and_the_audit_entry(): void
    {
        $armed = true;
        DB::listen(function (QueryExecuted $query) use (&$armed) {
            if ($armed && str_starts_with(strtolower($query->sql), 'update') && str_contains($query->sql, 'rtc_settings')) {
                throw new RuntimeException('Forced failure after the update.');
            }
        });

        try {
            $this->withoutExceptionHandling()->change('rtc', 'link');
            $this->fail('The forced failure must reach the caller.');
        } catch (RuntimeException $failure) {
            $this->assertSame('Forced failure after the update.', $failure->getMessage());
        }
        // Disarmed before teardown, whose rollback check also updates the row.
        $armed = false;

        $this->assertSame(['link'], DB::table('rtc_settings')->pluck('default_channel')->all());
        $this->assertSame(0, $this->auditCount());
    }

    /**
     * RTC05-V02, a deadlock that persists past the retries. Simulated: every attempt's update
     * fails with MariaDB error 1213 after the audit entry was written. Three real deadlocks in a
     * row cannot be produced deterministically; the real deadlock and its retry are proven in
     * RtcConcurrencyTest on MariaDB.
     */
    public function test_a_deadlock_on_every_attempt_rolls_back_whole_and_is_reported_not_hidden(): void
    {
        Exceptions::fake();
        $attempts = 0;
        $armed = true;
        DB::connection()->beforeExecuting(function (string $query) use (&$attempts, &$armed) {
            if ($armed && str_starts_with(strtolower(ltrim($query)), 'update') && str_contains($query, 'rtc_settings')) {
                $attempts++;

                throw new QueryException(DB::getDefaultConnection(), $query, [], new PDOException('SQLSTATE[40001]: Serialization failure: 1213 Deadlock found when trying to get lock; try restarting transaction'));
            }
        });

        $this->change('rtc', 'link')->assertStatus(500);
        // Disarmed before teardown, whose rollback check also updates the row.
        $armed = false;

        $this->assertSame(3, $attempts);
        $this->assertSame(['link'], DB::table('rtc_settings')->pluck('default_channel')->all());
        $this->assertSame(0, $this->auditCount());
        Exceptions::assertReported(fn (QueryException $failure) => str_contains($failure->getMessage(), '1213 Deadlock found'));
    }

    public function test_the_history_never_decides_the_value_and_the_readiness_page_warns_on_a_mismatch(): void
    {
        config(['anis_rtc.enabled' => true]);
        $this->change('rtc', 'link')->assertOk();
        $readiness = fn () => $this->actingAs($this->admin)->get(route('staff.bookings.readiness'))->assertOk();

        $readiness()->assertSeeInOrder(['إعداد وسيلة الاجتماع الافتراضية موجود وصالح', 'متحقق', 'إعداد وسيلة الاجتماع يطابق آخر تغيير مسجّل', 'متحقق']);

        // The audit log is append-only in the application; a test removes it with the query builder.
        DB::table('audit_logs')->where('action', AuditAction::MeetingChannelChanged->value)->delete();

        $this->actingAs($this->admin)->getJson(route('staff.settings.meetings'))->assertJson(['default_channel' => 'rtc', 'effective_default' => 'rtc', 'history' => []]);
        $readiness()->assertSeeInOrder(['إعداد وسيلة الاجتماع يطابق آخر تغيير مسجّل', 'غير متحقق']);
        $this->assertSame(['rtc'], DB::table('rtc_settings')->pluck('default_channel')->all());
    }

    public function test_the_readiness_page_has_no_meeting_checks_while_the_switch_is_off(): void
    {
        $this->actingAs($this->admin)->get(route('staff.bookings.readiness'))->assertOk()->assertDontSee('إعداد وسيلة الاجتماع');
    }

    public function test_a_second_settings_row_is_refused_through_the_model_too(): void
    {
        $this->expectException(QueryException::class);

        RtcSetting::query()->forceCreate(['singleton' => true, 'default_channel' => MeetingChannel::Rtc]);
    }
}
