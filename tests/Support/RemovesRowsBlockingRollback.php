<?php

namespace Tests\Support;

use Illuminate\Support\Facades\DB;

/**
 * The rollback that DatabaseMigrations runs after each test refuses, exactly as it must
 * on a real database, while a booking has no email (MB-D5), a session result or review
 * exists (SR controls), or a meeting link exists (LNK-1). A test that creates such rows removes its own before that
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
