<?php

namespace Tests\Feature\Catalog;

use App\Services\Catalog\CatalogOperationRefused;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use PDOException;
use RuntimeException;
use Tests\Support\CatalogTesting;
use Tests\TestCase;

/**
 * T02-01a: catalog operations run with a short session lock wait
 * (services_catalog.lock_wait_seconds, 5 s by default), the session's previous
 * value comes back after success and after failure, and the operation's own
 * exception is never replaced. MySQL and MariaDB only; SQLite is left alone.
 */
class CatalogLockWaitTest extends TestCase
{
    use CatalogTesting, LazilyRefreshDatabase;

    private ?int $seenDuringAudit = null;

    public function test_the_default_is_five_seconds(): void
    {
        $this->assertSame(5, config('services_catalog.lock_wait_seconds'));
    }

    public function test_nothing_is_set_on_sqlite(): void
    {
        if (DB::connection()->getDriverName() !== 'sqlite') {
            $this->markTestSkipped('SQLite only.');
        }

        $admin = $this->admin();
        $statements = [];
        DB::listen(function ($query) use (&$statements) {
            $statements[] = $query->sql;
        });

        $this->manager()->create($admin, $this->serviceData());

        $this->assertSame([], array_values(array_filter($statements, fn ($sql) => str_contains($sql, 'innodb_lock_wait_timeout'))));
    }

    public function test_the_operation_runs_with_the_catalog_wait_and_the_previous_value_returns(): void
    {
        $this->needsMariaDb();
        $admin = $this->admin();
        DB::statement('SET SESSION innodb_lock_wait_timeout = 37');
        $this->watchDuringAudit();

        $this->manager()->create($admin, $this->serviceData());

        $this->assertSame(5, $this->seenDuringAudit, 'The catalog wait applies while the operation runs.');
        $this->assertSame(37, $this->sessionWait(), 'The previous session value is back.');
    }

    public function test_the_configured_value_is_used(): void
    {
        $this->needsMariaDb();
        $admin = $this->admin();
        config(['services_catalog.lock_wait_seconds' => 7]);
        $this->watchDuringAudit();

        $this->manager()->create($admin, $this->serviceData());

        $this->assertSame(7, $this->seenDuringAudit);
    }

    public function test_a_refusal_restores_the_value_and_keeps_its_own_exception(): void
    {
        $this->needsMariaDb();
        $admin = $this->admin();
        $service = $this->createService($admin);
        DB::statement('SET SESSION innodb_lock_wait_timeout = 37');

        try {
            $this->manager()->deactivate($admin, $service, 'سبب كاف للإيقاف المؤقت.');
            $this->fail('An inactive service was deactivated again.');
        } catch (CatalogOperationRefused $refused) {
            $this->assertSame(['catalog' => 'الخدمة موقوفة مسبقًا.'], $refused->errors);
        }

        $this->assertSame(37, $this->sessionWait());
    }

    public function test_a_database_failure_restores_the_value_and_rethrows_the_same_exception(): void
    {
        $this->needsMariaDb();
        $admin = $this->admin();
        DB::statement('SET SESSION innodb_lock_wait_timeout = 37');
        $original = $this->queryException('insert into audit_logs');
        $this->throwOn('insert into `audit_logs`', $original);

        try {
            $this->manager()->create($admin, $this->serviceData());
            $this->fail('The failure was not raised.');
        } catch (QueryException $caught) {
            $this->assertSame($original, $caught, 'The operation\'s own exception, not another one.');
        }

        $this->assertSame(37, $this->sessionWait());
    }

    public function test_a_failed_restore_never_hides_the_original_exception(): void
    {
        $this->needsMariaDb();
        $admin = $this->admin();
        DB::statement('SET SESSION innodb_lock_wait_timeout = 37');
        Log::spy();
        $original = $this->queryException('insert into audit_logs');
        $this->throwOn('insert into `audit_logs`', $original);
        $this->throwOn('SET SESSION innodb_lock_wait_timeout = 37', new RuntimeException('restore failed'));

        try {
            $this->manager()->create($admin, $this->serviceData());
            $this->fail('The failure was not raised.');
        } catch (QueryException $caught) {
            $this->assertSame($original, $caught);
        }

        Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $message) => str_contains($message, 'could not be restored'));
    }

    public function test_a_failed_restore_after_success_keeps_the_result(): void
    {
        $this->needsMariaDb();
        $admin = $this->admin();
        DB::statement('SET SESSION innodb_lock_wait_timeout = 37');
        Log::spy();
        $this->throwOn('SET SESSION innodb_lock_wait_timeout = 37', new RuntimeException('restore failed'));

        $service = $this->manager()->create($admin, $this->serviceData());

        $this->assertTrue($service->exists);
        $this->assertSame(1, DB::table('services')->count(), 'The committed operation is not reported as failed.');
        Log::shouldHaveReceived('warning')->once();
    }

    // --- Helpers ---------------------------------------------------------------------------

    private function watchDuringAudit(): void
    {
        $reading = false;

        DB::connection()->beforeExecuting(function (string $query) use (&$reading) {
            if (! $reading && str_starts_with(strtolower(ltrim($query)), 'insert into `audit_logs`')) {
                $reading = true;
                $this->seenDuringAudit = $this->sessionWait();
                $reading = false;
            }
        });
    }

    private function throwOn(string $prefix, \Throwable $failure): void
    {
        DB::connection()->beforeExecuting(function (string $query) use ($prefix, $failure) {
            if (str_starts_with(ltrim($query), $prefix)) {
                throw $failure;
            }
        });
    }

    private function queryException(string $sql): QueryException
    {
        $pdo = new class extends PDOException
        {
            public function __construct()
            {
                parent::__construct("SQLSTATE[HY000]: General error: 1114 The table 'audit_logs' is full");
                $this->code = 'HY000';
                $this->errorInfo = ['HY000', 1114, "The table 'audit_logs' is full"];
            }
        };

        return new QueryException(DB::getDefaultConnection(), $sql, [], $pdo);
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
