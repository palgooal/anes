<?php

namespace Tests\Support;

use Illuminate\Support\Facades\DB;

/**
 * The rollback that DatabaseMigrations runs after each test refuses while a booking has
 * no email, exactly as it must on a real database (MB-D5). A test that creates such
 * bookings removes its own rows before that rollback.
 */
trait RemovesBookingsWithoutEmail
{
    protected function tearDown(): void
    {
        $this->removeBookingsWithoutEmail();

        parent::tearDown();
    }

    protected function removeBookingsWithoutEmail(): void
    {
        if (! isset($this->app)) {
            return;
        }
        // Only ever on an isolated test database, never on a real one.
        TestDatabaseGuard::assertSafe($this->app);
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        $ids = DB::table('bookings')->whereNull('email')->pluck('id');
        DB::table('booking_events')->whereIn('booking_id', $ids)->delete();
        DB::table('whatsapp_message_logs')->whereIn('booking_id', $ids)->delete();
        DB::table('bookings')->whereIn('id', $ids)->delete();
    }
}
