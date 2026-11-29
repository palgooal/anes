<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * T02-01a: the application talks to MySQL and MariaDB in UTC at session level,
 * whatever the server's own zone (production: SYSTEM = EET). TIMESTAMP columns
 * then store the instant the application meant. The server settings are not
 * changed.
 */
class DatabaseTimezoneTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_both_mysql_connections_use_utc_by_default(): void
    {
        $this->assertSame('UTC', config('app.timezone'));
        $this->assertSame('+00:00', config('database.connections.mysql.timezone'));
        $this->assertSame('+00:00', config('database.connections.mariadb.timezone'));
    }

    public function test_the_session_is_utc_and_the_server_setting_is_left_alone(): void
    {
        $this->needsMariaDb();

        $row = DB::selectOne('SELECT @@session.time_zone AS session_zone, @@global.time_zone AS global_zone, TIMESTAMPDIFF(SECOND, UTC_TIMESTAMP(), NOW()) AS drift');

        $this->assertSame('+00:00', $row->session_zone);
        $this->assertNotSame('+00:00', $row->global_zone, 'The test server runs in another zone, like production; only the session changes.');
        $this->assertSame(0, (int) $row->drift, 'NOW() is UTC in the application session.');
    }

    public function test_a_timestamp_stores_the_instant_the_application_meant(): void
    {
        $this->needsMariaDb();

        $instant = Carbon::parse('2026-11-24 19:55:27', 'UTC');
        $user = User::factory()->create(['created_at' => $instant]);

        $stored = DB::selectOne('SELECT UNIX_TIMESTAMP(created_at) AS epoch, created_at FROM users WHERE id = ?', [$user->id]);

        $this->assertSame($instant->getTimestamp(), (int) $stored->epoch);
        $this->assertSame('2026-11-24 19:55:27', $stored->created_at);
        $this->assertTrue($user->fresh()->created_at->equalTo($instant));
    }

    private function needsMariaDb(): void
    {
        if (! in_array(DB::connection()->getDriverName(), ['mariadb', 'mysql'], true)) {
            $this->markTestSkipped('Needs a MariaDB test database.');
        }
    }
}
