<?php

namespace Tests\Support;

use Illuminate\Support\Facades\DB;

/**
 * The rollback that DatabaseMigrations runs after each test refuses, exactly as it must
 * on a real database, while a booking has no email (MB-D5), a session result or review
 * exists (SR controls), a meeting link exists (LNK-1), or RTC data exist, the default meeting
 * channel is not "link" or RTC_ENABLED is true (RTC05-V04). A test that creates such rows removes its own before that
 * rollback, on an isolated test database only.
 */
trait RemovesRowsBlockingRollback
{
    protected function tearDown(): void
    {
        $this->removeRowsBlockingRollback();

        parent::tearDown();
    }

    protected function removeRowsBlockingRollback(): void
    {
        if (! isset($this->app)) {
            return;
        }
        // Only ever on an isolated test database, never on a real one.
        TestDatabaseGuard::assertSafe($this->app);
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        // RTC rows and RTC_ENABLED refuse the rollback the same way (RTC05-V04).
        config(['anis_rtc.enabled' => false]);
        foreach (['rtc_session_events', 'rtc_join_grants', 'booking_rtc_sessions'] as $table) {
            if (DB::getSchemaBuilder()->hasTable($table)) {
                DB::table($table)->delete();
            }
        }
        // A default channel other than "link" refuses it too; tests reset the migration's value.
        if (DB::getSchemaBuilder()->hasTable('rtc_settings')) {
            DB::table('rtc_settings')->update(['default_channel' => 'link']);
        }
        // Meeting links (LNK-1) refuse the rollback the same way.
        if (DB::getSchemaBuilder()->hasTable('booking_meeting_links')) {
            DB::table('booking_meeting_links')->delete();
        }
        if (DB::getSchemaBuilder()->hasTable('session_results')) {
            DB::table('session_results')->delete();
            DB::table('session_result_reviews')->delete();
        }
        $ids = DB::table('bookings')->whereNull('email')->pluck('id');
        DB::table('booking_events')->whereIn('booking_id', $ids)->delete();
        DB::table('whatsapp_message_logs')->whereIn('booking_id', $ids)->delete();
        DB::table('bookings')->whereIn('id', $ids)->delete();
    }
}
