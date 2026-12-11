<?php

namespace Tests\Feature\Rtc;

use App\MeetingChannel;
use App\Models\BookingRtcSession;
use App\Models\RtcJoinGrant;
use App\Models\RtcSessionEvent;
use App\Models\RtcSetting;
use App\Services\Rtc\RtcRollbackGuard;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\Support\RemovesRowsBlockingRollback;
use Tests\TestCase;

/**
 * The four RTC tables, the single setting row, and the protected rollback (VER-DB-07, RTC05-V04).
 * Runs on SQLite and on the isolated MariaDB test database.
 */
class RtcMigrationTest extends TestCase
{
    use DatabaseMigrations;
    use RemovesRowsBlockingRollback;

    public function test_the_setting_table_holds_one_link_row_and_refuses_a_second(): void
    {
        $this->assertSame([['singleton' => 1, 'default_channel' => 'link']], DB::table('rtc_settings')->get(['singleton', 'default_channel'])
            ->map(fn ($row) => ['singleton' => (int) $row->singleton, 'default_channel' => $row->default_channel])->all());

        $this->expectException(QueryException::class);
        DB::table('rtc_settings')->insert(['singleton' => true, 'default_channel' => 'rtc', 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_no_second_row_or_false_singleton_is_accepted_whatever_the_singleton_value(): void
    {
        $now = now();
        foreach ([
            fn () => DB::table('rtc_settings')->insert(['singleton' => false, 'default_channel' => 'link', 'created_at' => $now, 'updated_at' => $now]),
            fn () => DB::table('rtc_settings')->update(['singleton' => false]),
            fn () => RtcSetting::query()->forceCreate(['singleton' => false, 'default_channel' => MeetingChannel::Rtc]),
        ] as $attempt) {
            try {
                $attempt();
                $this->fail('A row with singleton other than true must be refused.');
            } catch (QueryException) {
                $this->assertSame([[1, 'link']], DB::table('rtc_settings')->get()->map(fn ($row) => [(int) $row->singleton, $row->default_channel])->all());
            }
        }
    }

    public function test_rollback_is_refused_while_the_default_is_rtc_and_the_check_never_changes_the_setting(): void
    {
        DB::table('rtc_settings')->update(['default_channel' => 'rtc', 'updated_at' => '2026-11-30 10:00:00']);

        $this->assertRollbackRefused('the default channel is not "link"');
        $this->assertSame([['rtc', '2026-11-30 10:00:00']], DB::table('rtc_settings')->get()->map(fn ($row) => [$row->default_channel, $row->updated_at])->all());

        // A passing check writes nothing either: the setting changes only through R12, with its audit.
        DB::table('rtc_settings')->update(['default_channel' => 'link']);
        RtcRollbackGuard::assertRollbackAllowed();
        RtcRollbackGuard::release();
        $this->assertSame([['link', '2026-11-30 10:00:00']], DB::table('rtc_settings')->get()->map(fn ($row) => [$row->default_channel, $row->updated_at])->all());
        $this->assertSame(0, DB::table('audit_logs')->count());
    }

    public function test_a_refused_rollback_check_changes_nothing(): void
    {
        DB::table('rtc_settings')->update(['default_channel' => 'rtc']);
        BookingRtcSession::factory()->ended()->create();

        $this->assertRollbackRefused('bookings are pinned');
        $this->assertSame(['rtc'], DB::table('rtc_settings')->pluck('default_channel')->all());
    }

    public function test_rtc_is_disabled_by_default(): void
    {
        $this->assertFalse(config('anis_rtc.enabled'));
    }

    public function test_migrate_rollback_and_migrate_again_recreates_the_tables_and_the_link_row(): void
    {
        Artisan::call('migrate:rollback', ['--step' => 4, '--force' => true]);
        foreach (RtcRollbackGuard::TABLES as $table) {
            $this->assertFalse(Schema::hasTable($table), $table);
        }
        $this->assertTrue(Schema::hasTable('bookings'));
        $this->assertTrue(Schema::hasTable('booking_meeting_links'));

        Artisan::call('migrate', ['--force' => true]);
        foreach (RtcRollbackGuard::TABLES as $table) {
            $this->assertTrue(Schema::hasTable($table), $table);
        }
        // Re-applying never restores the earlier value: an administrator sets it again (DATABASE 7).
        $this->assertSame(['link'], DB::table('rtc_settings')->pluck('default_channel')->all());
    }

    /**
     * V04-C11, failure injection: the rollback fails right after rtc_join_grants is dropped, before
     * its migration record is removed. Laravel runs a down() in a transaction only on PostgreSQL
     * and SQL Server, so on SQLite as on MariaDB the drop stands while its record stays (V04-C03,
     * accepted limitation). Nothing is lost (the guard allowed only empty tables), the setting is
     * unchanged, and the recovery restores the schema: the rollback is run again to its end,
     * then migrate.
     */
    public function test_a_rollback_that_fails_after_a_drop_is_recovered_with_nothing_lost(): void
    {
        $setting = DB::table('rtc_settings')->first(['default_channel', 'updated_at']);
        $armed = true;
        DB::listen(function (QueryExecuted $query) use (&$armed) {
            if ($armed && str_starts_with(strtolower($query->sql), 'drop table') && str_contains($query->sql, 'rtc_join_grants')) {
                throw new RuntimeException('Injected failure after the drop.');
            }
        });

        try {
            Artisan::call('migrate:rollback', ['--step' => 4, '--force' => true]);
            $this->fail('The injected failure must stop the rollback.');
        } catch (RuntimeException $failure) {
            $this->assertSame('Injected failure after the drop.', $failure->getMessage());
        }
        $armed = false;

        $this->assertSame([false, false, true, true], array_map(fn (string $table) => Schema::hasTable($table), RtcRollbackGuard::TABLES));
        $this->assertSame(3, DB::table('migrations')->where('migration', 'like', '%rtc%')->count());
        $this->assertEquals($setting, DB::table('rtc_settings')->first(['default_channel', 'updated_at']));

        // The dropped table's record is still there, so migrate alone would skip it: the rollback is
        // run again to its end (dropIfExists passes over the missing table), then migrate.
        $this->assertSame(0, Artisan::call('migrate:rollback', ['--step' => 3, '--force' => true]));
        $this->assertSame([false, false, false, false], array_map(fn (string $table) => Schema::hasTable($table), RtcRollbackGuard::TABLES));
        $this->assertSame(0, DB::table('migrations')->where('migration', 'like', '%rtc%')->count());
        $this->assertSame(0, Artisan::call('migrate', ['--force' => true]));
        $this->assertSame([true, true, true, true], array_map(fn (string $table) => Schema::hasTable($table), RtcRollbackGuard::TABLES));
        $this->assertSame(4, DB::table('migrations')->where('migration', 'like', '%rtc%')->count());
        $this->assertSame(['link'], DB::table('rtc_settings')->pluck('default_channel')->all());

        // After recovery a full rollback and migrate run as usual.
        $this->assertSame(0, Artisan::call('migrate:rollback', ['--step' => 4, '--force' => true]));
        $this->assertSame([false, false, false, false], array_map(fn (string $table) => Schema::hasTable($table), RtcRollbackGuard::TABLES));
        $this->assertSame(0, Artisan::call('migrate', ['--force' => true]));
        $this->assertFalse(RtcRollbackGuard::inProgress());
    }

    public function test_rollback_is_refused_while_a_booking_is_pinned_even_after_its_meeting_ended(): void
    {
        $session = BookingRtcSession::factory()->ended()->create();

        $this->assertRollbackRefused('bookings are pinned');
        $this->assertTrue(BookingRtcSession::query()->whereKey($session->id)->exists());
    }

    public function test_rollback_is_refused_while_a_meeting_is_active_or_its_end_is_unverified(): void
    {
        BookingRtcSession::factory()->ending()->create();

        $this->assertRollbackRefused('its end is not verified');
    }

    public function test_rollback_is_refused_while_grants_or_events_exist(): void
    {
        RtcJoinGrant::factory()->create();
        RtcSessionEvent::factory()->create(['booking_rtc_session_id' => null, 'source' => 'webhook', 'event' => 'room_finished']);

        $message = $this->assertRollbackRefused('join grants exist');
        $this->assertStringContainsString('meeting events exist', $message);
    }

    public function test_rollback_is_refused_while_rtc_is_enabled_even_without_data(): void
    {
        config(['anis_rtc.enabled' => true]);

        $this->assertRollbackRefused('RTC_ENABLED is true');
    }

    /**
     * Assert the four-step rollback is refused with $reason and that no RTC table was dropped
     * (V04-C03).
     */
    private function assertRollbackRefused(string $reason): string
    {
        try {
            Artisan::call('migrate:rollback', ['--step' => 4, '--force' => true]);
            $this->fail('The rollback must be refused.');
        } catch (RuntimeException $refused) {
            $this->assertStringContainsString('Rollback refused', $refused->getMessage());
            $this->assertStringContainsString($reason, $refused->getMessage());
        }
        foreach (RtcRollbackGuard::TABLES as $table) {
            $this->assertTrue(Schema::hasTable($table), $table.' must not be dropped by a refused rollback.');
        }
        $this->assertSame(4, DB::table('migrations')->where('migration', 'like', '%rtc%')->count());

        return $refused->getMessage();
    }
}
