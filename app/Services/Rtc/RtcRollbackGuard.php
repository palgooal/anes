<?php

namespace App\Services\Rtc;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * The check every RTC migration runs before it drops its table (RTC05-V04).
 *
 * The default rollback is refused, before any table is dropped, while:
 * - RTC_ENABLED is true: the feature is disabled with the switch, not by dropping tables (V04-C06);
 * - any generation row exists: it is a booking's channel pin, and dropping it would turn an RTC
 *   booking into a link booking (V04-C01, C05, C10);
 * - a generation is not ended, or its end is not verified (V04-C02);
 * - any grant or technical event exists (V04-C01).
 *
 * The first migration rolled back (rtc_session_events) checks all four tables, so a refusal
 * leaves every table in place (V04-C03). The check runs in one transaction that locks the
 * rtc_settings row exclusively and reads every table with a locking read: a confirmation that
 * pins a booking holds the same row shared, so it either commits before the check sees it or
 * waits until the check ends. When the check passes it sets the default to "link" before it
 * releases the lock, so a process that still runs with RTC_ENABLED true from an older
 * configuration can no longer pin a booking while the later migrations drop their tables
 * (V04-C04). Every later down() checks again before its own drop. The value is not audited:
 * the rollback is a deployment change, and re-applying the migration creates "link" anyway.
 *
 * Limits (V04-C03 and C04 stay PARTIAL): the drops are DDL, which MariaDB commits one by one,
 * so the four drops are not one atomic step. A failure between two drops leaves the later
 * tables in place and empty; running migrate again restores the schema, and no data is lost.
 *
 * There is no exceptional rollback path in this release: no flag, option or environment value
 * bypasses this check. An exceptional rollback needs its own approval, export and restore
 * verification (V04-C07 to C09), which are not implemented, so RTC05-V04 stays open (V04-C12).
 */
class RtcRollbackGuard
{
    /** The RTC tables in rollback order (ANIS-RTC-005-DATABASE 7). */
    public const TABLES = ['rtc_session_events', 'rtc_join_grants', 'booking_rtc_sessions', 'rtc_settings'];

    /**
     * Throw before anything is dropped when the rollback would lose RTC data. Nothing is
     * changed either way.
     */
    public static function assertRollbackAllowed(): void
    {
        if ((bool) config('anis_rtc.enabled')) {
            throw new RuntimeException('Rollback refused: RTC_ENABLED is true. Disable integrated meetings first. Nothing was changed.');
        }

        $reasons = DB::transaction(function (): array {
            if (Schema::hasTable('rtc_settings')) {
                DB::table('rtc_settings')->lockForUpdate()->get(['id']);
            }

            $reasons = [];
            if (Schema::hasTable('booking_rtc_sessions')) {
                if (DB::table('booking_rtc_sessions')->lockForUpdate()->first(['id']) !== null) {
                    $reasons[] = 'bookings are pinned to integrated meetings';
                }
                if (DB::table('booking_rtc_sessions')->where(fn ($query) => $query->where('status', '<>', 'ended')->orWhereNull('end_verified_at'))
                    ->lockForUpdate()->first(['id']) !== null) {
                    $reasons[] = 'a meeting is active or its end is not verified';
                }
            }
            foreach (['rtc_join_grants' => 'join grants exist', 'rtc_session_events' => 'meeting events exist'] as $table => $reason) {
                if (Schema::hasTable($table) && DB::table($table)->lockForUpdate()->first(['id']) !== null) {
                    $reasons[] = $reason;
                }
            }

            // Nothing to keep: before the lock is released, close the default to "link". A
            // process still running with an older configuration where RTC_ENABLED is true then
            // reads "link" and pins nothing while the remaining tables are dropped (V04-C04).
            if ($reasons === [] && Schema::hasTable('rtc_settings')) {
                DB::table('rtc_settings')->update(['default_channel' => 'link', 'updated_at' => now()]);
            }

            return $reasons;
        });

        if ($reasons !== []) {
            throw new RuntimeException('Rollback refused: '.implode('; ', $reasons).'. Nothing was changed.');
        }
    }
}
