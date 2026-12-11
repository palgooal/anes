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
 * - the default channel is "rtc": it is set back to "link" through the audited setting first, so
 *   the rollback itself changes no setting and every change keeps its audit entry;
 * - any generation row exists: it is a booking's channel pin, and dropping it would turn an RTC
 *   booking into a link booking (V04-C01, C05, C10);
 * - a generation is not ended, or its end is not verified (V04-C02);
 * - any grant or technical event exists (V04-C01).
 *
 * The first migration rolled back (rtc_session_events) checks all four tables, so a refusal
 * leaves every table in place (V04-C03). The check runs in one transaction that locks the
 * rtc_settings row exclusively and reads every table with a locking read: a confirmation that
 * pins a booking holds the same row shared, so it either commits before the check sees it or
 * waits until the check ends. Every later down() checks again before its own drop.
 *
 * The whole rollback (V04-C04): on MariaDB the first check takes a named lock of this database
 * for the connection, and keeps it across the four down() calls until rtc_settings is dropped
 * or the rollback is refused; the connection's end releases it too. While it is held the setting
 * refuses every change (RtcChannelSetting::change()), so the default stays "link" and a process
 * that still runs with RTC_ENABLED true from an older configuration pins nothing. A second
 * rollback started meanwhile is refused. SQLite has no named locks: there the protection is the
 * per-drop check only.
 *
 * Limits (V04-C03, PARTIAL, accepted by the owner): Laravel wraps a down() in a transaction only
 * on PostgreSQL and SQL Server, so on SQLite and MariaDB each drop is committed on its own and
 * the four drops are not one atomic step. A permitted rollback drops only empty tables (and the
 * "link" row that migrate creates again), so a partial rollback loses no data. The recovery
 * depends on where it failed:
 * - before a drop: the tables not yet rolled back are in place with their migration records;
 *   migrate restores the schema;
 * - after a drop, before its migration record is removed (the case tested on SQLite and
 *   MariaDB): run migrate:rollback again for the remaining RTC steps (dropIfExists passes over
 *   the missing table), then migrate. Migrate alone would skip the table whose record remains.
 * The guard checks again on every retry.
 *
 * There is no exceptional rollback path in this release: no flag, option or environment value
 * bypasses this check. Under amendment V04-A1, V04-C07 to C09 (independent approval, export and
 * verified restore) do not apply to this release and remain mandatory for any future
 * exceptional rollback, which needs its own decision and prior approval.
 */
class RtcRollbackGuard
{
    /** The RTC tables in rollback order (ANIS-RTC-005-DATABASE 7). */
    public const TABLES = ['rtc_session_events', 'rtc_join_grants', 'booking_rtc_sessions', 'rtc_settings'];

    /**
     * Throw before anything is dropped when the rollback would lose RTC data or change the
     * setting. Nothing is changed either way.
     */
    public static function assertRollbackAllowed(): void
    {
        if ((bool) config('anis_rtc.enabled')) {
            throw new RuntimeException('Rollback refused: RTC_ENABLED is true. Disable integrated meetings first. Nothing was changed.');
        }
        if (! self::hold()) {
            throw new RuntimeException('Rollback refused: another rollback of the RTC tables is running. Nothing was changed.');
        }

        $reasons = DB::transaction(function (): array {
            $reasons = [];
            if (Schema::hasTable('rtc_settings')) {
                $values = DB::table('rtc_settings')->lockForUpdate()->pluck('default_channel');
                if ($values->contains(fn ($value) => $value !== 'link')) {
                    $reasons[] = 'the default channel is not "link"; change it in the meeting settings first';
                }
            }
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

            return $reasons;
        });

        if ($reasons !== []) {
            self::release();

            throw new RuntimeException('Rollback refused: '.implode('; ', $reasons).'. Nothing was changed.');
        }
    }

    /** Whether a rollback of the RTC tables holds its lock on another connection (MariaDB only). */
    public static function inProgress(): bool
    {
        if (! self::hasNamedLocks()) {
            return false;
        }
        $holder = DB::selectOne('SELECT IS_USED_LOCK(?) AS holder', [self::lockName()])->holder;

        return $holder !== null && (int) $holder !== (int) DB::selectOne('SELECT CONNECTION_ID() AS id')->id;
    }

    /** End of the rollback: called after rtc_settings is dropped, and on every refusal. */
    public static function release(): void
    {
        if (self::hasNamedLocks() && self::holdsLock()) {
            DB::selectOne('SELECT RELEASE_LOCK(?) AS released', [self::lockName()]);
        }
    }

    /** Take the rollback lock once per connection, without waiting. False when another holds it. */
    private static function hold(): bool
    {
        if (! self::hasNamedLocks() || self::holdsLock()) {
            return true;
        }

        return (int) DB::selectOne('SELECT GET_LOCK(?, 0) AS acquired', [self::lockName()])->acquired === 1;
    }

    private static function holdsLock(): bool
    {
        return (bool) DB::selectOne('SELECT IS_USED_LOCK(?) = CONNECTION_ID() AS mine', [self::lockName()])->mine;
    }

    private static function hasNamedLocks(): bool
    {
        return in_array(DB::connection()->getDriverName(), ['mariadb', 'mysql'], true);
    }

    /** One lock per database, so separate databases on one server do not block each other. */
    private static function lockName(): string
    {
        return substr('anis_rtc_rollback:'.DB::connection()->getDatabaseName(), 0, 64);
    }
}
