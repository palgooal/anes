<?php

namespace Tests\Feature\Concurrency;

use App\Services\Catalog\CatalogGuard;
use App\Services\Concurrency\LockWait;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Tests\TestCase;

/**
 * The shared lock wait (docs/03-design/ANIS-BOOKING-ENGINE-001.md 5.1, BKE-AC-26):
 * the mechanism extracted from CatalogGuard, used with any number of seconds and
 * any log scope. The catalog's own behaviour stays covered by CatalogLockWaitTest.
 */
class LockWaitTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_it_returns_the_operation_result_on_any_driver(): void
    {
        $this->assertSame('done', app(LockWait::class)->run(fn () => 'done', 3, 'Test'));
    }

    public function test_nothing_is_set_on_sqlite(): void
    {
        if (DB::connection()->getDriverName() !== 'sqlite') {
            $this->markTestSkipped('SQLite only.');
        }

        $statements = [];
        DB::listen(function ($query) use (&$statements) {
            $statements[] = $query->sql;
        });

        app(LockWait::class)->run(fn () => DB::select('select 1'), 3, 'Test');

        $this->assertSame([], array_values(array_filter($statements, fn ($sql) => str_contains($sql, 'innodb_lock_wait_timeout'))));
    }

    public function test_the_given_seconds_apply_and_the_previous_value_returns(): void
    {
        $this->needsMariaDb();
        DB::statement('SET SESSION innodb_lock_wait_timeout = 37');

        $during = app(LockWait::class)->run(fn () => $this->sessionWait(), 3, 'Test');

        $this->assertSame(3, $during);
        $this->assertSame(37, $this->sessionWait());
    }

    public function test_at_least_one_second_is_used(): void
    {
        $this->needsMariaDb();

        $this->assertSame(1, app(LockWait::class)->run(fn () => $this->sessionWait(), 0, 'Test'));
    }

    public function test_the_value_returns_after_a_failure_and_the_same_exception_is_rethrown(): void
    {
        $this->needsMariaDb();
        DB::statement('SET SESSION innodb_lock_wait_timeout = 37');
        $original = new RuntimeException('operation failed');

        try {
            app(LockWait::class)->run(fn () => throw $original, 3, 'Test');
            $this->fail('The failure was not raised.');
        } catch (RuntimeException $caught) {
            $this->assertSame($original, $caught);
        }

        $this->assertSame(37, $this->sessionWait());
    }

    public function test_a_failed_restore_is_logged_with_the_given_scope(): void
    {
        $this->needsMariaDb();
        DB::statement('SET SESSION innodb_lock_wait_timeout = 37');
        Log::spy();
        DB::connection()->beforeExecuting(function (string $query) {
            if (str_starts_with(ltrim($query), 'SET SESSION innodb_lock_wait_timeout = 37')) {
                throw new RuntimeException('restore failed');
            }
        });

        $this->assertSame('kept', app(LockWait::class)->run(fn () => 'kept', 3, 'Bookings'));

        Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $message) => $message === 'Bookings: the session lock wait could not be restored.');
    }

    public function test_the_catalog_keeps_its_setting_and_log_prefix(): void
    {
        $this->needsMariaDb();
        config(['services_catalog.lock_wait_seconds' => 7]);
        DB::statement('SET SESSION innodb_lock_wait_timeout = 37');
        Log::spy();
        DB::connection()->beforeExecuting(function (string $query) {
            if (str_starts_with(ltrim($query), 'SET SESSION innodb_lock_wait_timeout = 37')) {
                throw new RuntimeException('restore failed');
            }
        });

        $this->assertSame(7, app(CatalogGuard::class)->withLockWait(fn () => $this->sessionWait()));

        Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $message) => $message === 'Catalog: the session lock wait could not be restored.');
    }

    private function sessionWait(): int
    {
        return (int) DB::selectOne('SELECT @@SESSION.innodb_lock_wait_timeout AS s')->s;
    }

    private function needsMariaDb(): void
    {
        if (! in_array(DB::connection()->getDriverName(), ['mariadb', 'mysql'], true)) {
            $this->markTestSkipped('Needs a MariaDB test database.');
        }
    }
}
