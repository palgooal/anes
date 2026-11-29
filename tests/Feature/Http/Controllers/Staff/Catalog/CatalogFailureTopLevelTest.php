<?php

namespace Tests\Feature\Http\Controllers\Staff\Catalog;

use App\Http\Controllers\Staff\Catalog\CatalogFailureMessages;
use App\Models\Service;
use App\Models\ServiceProvider;
use App\Models\User;
use Illuminate\Database\Events\TransactionCommitting;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Testing\TestResponse;
use PDO;
use PDOException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\CatalogTesting;
use Tests\TestCase;

/**
 * SVC-ERR-16 through HTTP with the operation's own top-level transaction: no test
 * transaction around it (DatabaseMigrations), so COMMIT and ROLLBACK are real
 * (REV-B6-01, REV-B6-03). After every failure the data is read back and compared
 * with what it was before:
 * - on MariaDB from an independent connection (a second PDO),
 * - on SQLite (in memory, a single connection by nature) from the same connection,
 *   once it is back at transaction level 0 with no transaction open.
 */
class CatalogFailureTopLevelTest extends TestCase
{
    use CatalogTesting, DatabaseMigrations;

    private const TABLES = ['services', 'service_providers', 'service_eligibilities', 'audit_logs', 'users', 'catalog_locks'];

    private User $admin;

    private Service $active;

    private Service $inactive;

    private Service $other;

    private ServiceProvider $linked;

    private ServiceProvider $free;

    private User $account;

    private ?PDO $other_connection = null;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.debug' => false]);
        $this->admin = $this->admin();
        $this->active = $this->createService($this->admin, ['name' => 'خدمة مفعلة (تجريبي)']);
        $this->manager()->activate($this->admin, $this->active);
        $this->inactive = $this->createService($this->admin, ['name' => 'خدمة موقوفة (تجريبي)']);
        $this->other = $this->createService($this->admin, ['name' => 'خدمة ثالثة (تجريبي)']);
        $this->linked = $this->providers()->createProfile($this->admin, User::factory()->create(), 'إرشاد');
        $this->free = $this->providers()->createProfile($this->admin, User::factory()->create(), 'إرشاد');
        $this->providers()->grant($this->admin, $this->active, $this->linked);
        $this->account = User::factory()->create();

        $this->assertSame(0, DB::transactionLevel(), 'No test transaction around the operations.');
    }

    protected function tearDown(): void
    {
        $pdo = DB::connection()->getRawPdo();

        if ($pdo instanceof PDO && $pdo->inTransaction()) {
            $pdo->rollBack();
        }

        if ($this->other_connection?->inTransaction()) {
            $this->other_connection->rollBack();
        }

        $this->other_connection = null;

        parent::tearDown();
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function operations(): array
    {
        return array_combine($names = ['create', 'update', 'activate', 'deactivate', 'move', 'create-profile', 'specialization', 'grant', 'revoke'], array_map(fn ($name) => [$name], $names));
    }

    #[DataProvider('operations')]
    public function test_an_operational_failure_rolls_the_real_transaction_back(string $operation): void
    {
        $before = $this->state();
        $this->failOnAuditInsert($this->operationalFailure());

        [$page, $response] = $this->send($operation);

        $response->assertRedirect($page)->assertSessionHasErrors(['catalog' => CatalogFailureMessages::SAVE_FAILED]);
        $this->assertClosed();
        $this->assertSame($before, $this->state(), 'Read back after the real rollback: nothing kept.');
    }

    public function test_a_real_lock_wait_timeout_through_http_shows_the_message_and_keeps_nothing(): void
    {
        $this->needsMariaDb();
        $before = $this->state();

        // An independent connection holds a locking read on the whole audit table, so
        // the operation's audit insert waits. The catalog's own lock wait (T02-01a) is
        // shortened to 1 s for this test; the operation retries (3 attempts), then
        // gives up, and the session's previous value is back afterwards.
        $this->other()->beginTransaction();
        $this->other()->query('SELECT * FROM audit_logs FOR UPDATE')->fetchAll();
        config(['services_catalog.lock_wait_seconds' => 1]);
        DB::statement('SET SESSION innodb_lock_wait_timeout = 37');
        Log::spy();

        $started = microtime(true);
        $this->actingAs($this->admin)->from($page = route('staff.services.show', $this->active))
            ->post(route('staff.services.deactivate', $this->active), ['form' => 'deactivate', 'reason' => 'سبب كاف للإيقاف المؤقت.'])
            ->assertRedirect($page)
            ->assertSessionHasErrors(['catalog' => CatalogFailureMessages::SAVE_FAILED]);
        $elapsed = microtime(true) - $started;

        $this->other()->rollBack();
        $this->assertGreaterThanOrEqual(2.5, $elapsed, 'Three real lock waits of about 1 s each.');
        $this->assertLessThan(20, $elapsed);
        $this->assertSame(37, (int) DB::selectOne('SELECT @@SESSION.innodb_lock_wait_timeout AS s')->s, 'The session value is back.');
        $this->assertClosed();
        $this->assertSame($before, $this->state());
        Log::shouldHaveReceived('error')->once()->withArgs(fn (string $message, array $context) => $context['failure'] === 'lock_wait_timeout'
            && $context['driver_code'] === 1205
            && $context['statement'] === 'insert audit_logs');
    }

    public function test_a_connection_killed_during_the_operation_is_not_reported_as_not_saved(): void
    {
        $this->needsMariaDb();
        $before = $this->state();

        // The operation waits on the lock, then its connection is killed from the
        // independent one: the rollback cannot run on the client side, so the outcome
        // is not stated to the user (server error). The server rolls back by itself.
        $this->other()->beginTransaction();
        $this->other()->query('SELECT * FROM audit_logs FOR UPDATE')->fetchAll();
        $victim = (int) DB::selectOne('SELECT CONNECTION_ID() AS id')->id;
        $this->assertSame(5, config('services_catalog.lock_wait_seconds'), 'The default catalog lock wait.');

        $killer = $this->killAfter($victim, 1.0);
        $started = microtime(true);
        $this->actingAs($this->admin)->from(route('staff.services.show', $this->active))
            ->post(route('staff.services.deactivate', $this->active), ['form' => 'deactivate', 'reason' => 'سبب كاف للإيقاف المؤقت.'])
            ->assertStatus(500)
            ->assertDontSee(CatalogFailureMessages::SAVE_FAILED);
        proc_close($killer);
        $this->assertLessThan(4.5, microtime(true) - $started, 'Ended by the kill, not by the 5 s lock wait.');

        $this->other()->rollBack();
        DB::purge();
        $this->assertSame($before, $this->state(), 'The server rolled the killed transaction back.');
    }

    public function test_a_failed_commit_is_a_server_error_because_the_outcome_is_unknown(): void
    {
        $before = $this->state();

        // MySQL error 1180 "Got error during COMMIT". PDO::commit() failing throws a
        // PDOException, never a QueryException: the user is not told it was not saved.
        Event::listen(TransactionCommitting::class, function () {
            throw new class extends PDOException
            {
                public function __construct()
                {
                    parent::__construct('SQLSTATE[HY000]: General error: 1180 Got error 5 during COMMIT');
                    $this->code = 'HY000';
                    $this->errorInfo = ['HY000', 1180, 'Got error 5 during COMMIT'];
                }
            };
        });

        $this->actingAs($this->admin)->from(route('staff.services.show', $this->active))
            ->post(route('staff.services.deactivate', $this->active), ['form' => 'deactivate', 'reason' => 'سبب كاف للإيقاف المؤقت.'])
            ->assertStatus(500)
            ->assertDontSee(CatalogFailureMessages::SAVE_FAILED);

        Event::forget(TransactionCommitting::class);
        $pdo = DB::connection()->getRawPdo();
        if ($pdo instanceof PDO && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $this->assertSame($before, $this->state());
    }

    public function test_an_operational_error_that_leaves_a_transaction_open_is_a_server_error(): void
    {
        // A statement run while committing (a listener writing to the database) that
        // fails: Laravel lowers its level but leaves the PDO transaction open. The
        // outcome is not known to be a rollback, so nothing is claimed.
        Event::listen(TransactionCommitting::class, function () {
            throw new QueryException(DB::getDefaultConnection(), 'insert into audit_logs', [], $this->operationalFailure());
        });

        $this->actingAs($this->admin)->from(route('staff.services.show', $this->active))
            ->post(route('staff.services.deactivate', $this->active), ['form' => 'deactivate', 'reason' => 'سبب كاف للإيقاف المؤقت.'])
            ->assertStatus(500)
            ->assertDontSee(CatalogFailureMessages::SAVE_FAILED);

        Event::forget(TransactionCommitting::class);
    }

    public function test_a_failed_lock_wait_restore_closes_the_connection_after_success(): void
    {
        $this->needsMariaDb();
        DB::statement('SET SESSION innodb_lock_wait_timeout = 37');
        $this->throwOnRestore();

        $service = $this->manager()->create($this->admin, $this->serviceData(['name' => 'خدمة بعد فشل الاستعادة (تجريبي)']));

        $this->assertTrue($service->exists, 'The committed operation keeps its result.');
        $this->assertNull(DB::connection()->getRawPdo(), 'The connection with the catalog value was closed.');
        $this->assertFreshSession();
    }

    public function test_a_failed_lock_wait_restore_closes_the_connection_and_keeps_the_original_exception(): void
    {
        $this->needsMariaDb();
        DB::statement('SET SESSION innodb_lock_wait_timeout = 37');
        $original = new QueryException(DB::getDefaultConnection(), 'insert into audit_logs', [], $this->operationalFailure());
        DB::connection()->beforeExecuting(function (string $query) use ($original) {
            if (str_starts_with($query, 'insert into `audit_logs`')) {
                throw $original;
            }
        });
        $this->throwOnRestore();

        try {
            $this->manager()->create($this->admin, $this->serviceData(['name' => 'خدمة لن تُحفظ (تجريبي)']));
            $this->fail('The failure was not raised.');
        } catch (QueryException $caught) {
            $this->assertSame($original, $caught);
        }

        $this->assertNull(DB::connection()->getRawPdo());
        $this->assertFreshSession();
        $this->assertSame(0, Service::query()->where('name', 'خدمة لن تُحفظ (تجريبي)')->count());
    }

    private function throwOnRestore(): void
    {
        DB::connection()->beforeExecuting(function (string $query) {
            if ($query === 'SET SESSION innodb_lock_wait_timeout = 37') {
                throw new \RuntimeException('restore failed');
            }
        });
    }

    /** A new connection: the server's default lock wait and the configured UTC session. */
    private function assertFreshSession(): void
    {
        $row = DB::selectOne('SELECT @@SESSION.innodb_lock_wait_timeout AS session_wait, @@GLOBAL.innodb_lock_wait_timeout AS global_wait, @@SESSION.time_zone AS zone');

        $this->assertSame((int) $row->global_wait, (int) $row->session_wait);
        $this->assertNotSame(5, (int) $row->session_wait);
        $this->assertSame('+00:00', $row->zone);
    }

    // --- Helpers ---------------------------------------------------------------------------

    /**
     * @return array{0: string, 1: TestResponse}
     */
    private function send(string $operation): array
    {
        $service = route('staff.services.show', $this->active);
        $provider = route('staff.providers.show', $this->free);
        $as = fn (string $page) => $this->actingAs($this->admin)->from($page);

        return match ($operation) {
            'create' => [$page = route('staff.services.create'), $as($page)->post(route('staff.services.store'), $this->serviceData(['name' => 'خدمة جديدة (تجريبي)']))],
            'update' => [$page = route('staff.services.edit', $this->active), $as($page)->put(route('staff.services.update', $this->active), $this->serviceData(['name' => 'خدمة مفعلة (تجريبي)', 'duration_minutes' => 60]))],
            'activate' => [$page = route('staff.services.show', $this->inactive), $as($page)->post(route('staff.services.activate', $this->inactive), ['form' => 'activate'])],
            'deactivate' => [$service, $as($service)->post(route('staff.services.deactivate', $this->active), ['form' => 'deactivate', 'reason' => 'سبب كاف للإيقاف المؤقت.'])],
            'move' => [$page = route('staff.services.index'), $as($page)->post(route('staff.services.move', $this->other), ['direction' => 'up'])],
            'create-profile' => [$page = route('staff.providers.create'), $as($page)->post(route('staff.providers.store'), ['user_id' => $this->account->id, 'specialization' => 'إرشاد'])],
            'specialization' => [$provider, $as($provider)->put(route('staff.providers.update', $this->free), ['specialization' => 'تخصص جديد'])],
            'grant' => [$provider, $as($provider)->post(route('staff.eligibilities.store'), ['form' => 'grant', 'service_id' => $this->other->id, 'service_provider_id' => $this->free->id])],
            'revoke' => [$service, $as($service)->delete(route('staff.eligibilities.destroy', [$this->active, $this->linked]), ['form' => 'revoke-'.$this->linked->id, 'reason' => 'سبب كاف للإزالة.'])],
        };
    }

    /**
     * Every row of the catalog tables and the users, read from an independent
     * connection on MariaDB, or from the only connection on SQLite.
     *
     * @return array<string, list<array<string, mixed>>>
     */
    private function state(): array
    {
        $state = [];

        foreach (self::TABLES as $table) {
            $order = $table === 'catalog_locks' ? 'name' : 'id';
            $state[$table] = $this->isMariaDb()
                ? $this->fresh()->query("SELECT * FROM {$table} ORDER BY {$order}")->fetchAll(PDO::FETCH_ASSOC)
                : DB::table($table)->orderBy($order)->get()->map(fn ($row) => (array) $row)->all();
        }

        return $state;
    }

    private function assertClosed(): void
    {
        $this->assertSame(0, DB::transactionLevel());
        $pdo = DB::connection()->getRawPdo();
        $this->assertFalse($pdo instanceof PDO && $pdo->inTransaction(), 'No transaction left open on the connection.');
    }

    private function failOnAuditInsert(PDOException $failure): void
    {
        DB::connection()->beforeExecuting(function (string $query) use ($failure) {
            if (str_starts_with(strtolower(ltrim($query)), 'insert') && str_contains($query, 'audit_logs')) {
                throw new QueryException(DB::getDefaultConnection(), $query, [], $failure);
            }
        });
    }

    private function operationalFailure(): PDOException
    {
        [$state, $code, $text] = $this->isMariaDb()
            ? ['HY000', 1114, "The table 'audit_logs' is full"]
            : ['HY000', 13, 'database or disk is full'];

        return new class($state, $code, $text) extends PDOException
        {
            public function __construct(string $state, int $code, string $text)
            {
                parent::__construct("SQLSTATE[{$state}]: General error: {$code} {$text}");
                $this->code = $state;
                $this->errorInfo = [$state, $code, $text];
            }
        };
    }

    /**
     * Kill a connection from another process after a delay (the request blocks
     * this process while it waits on the lock).
     *
     * @return resource
     */
    private function killAfter(int $connectionId, float $seconds)
    {
        $config = config('database.connections.'.config('database.default'));
        // The credentials go through the environment, never the command line.
        $script = sprintf(
            'usleep(%d); $pdo = new PDO(getenv("ANIS_KILL_DSN"), getenv("ANIS_KILL_USER"), getenv("ANIS_KILL_PASSWORD")); $pdo->exec("KILL %d");',
            (int) ($seconds * 1_000_000),
            $connectionId,
        );

        $process = proc_open([PHP_BINARY, '-r', $script], [], $pipes, null, getenv() + [
            'ANIS_KILL_DSN' => "mysql:host={$config['host']};port={$config['port']};dbname={$config['database']}",
            'ANIS_KILL_USER' => (string) $config['username'],
            'ANIS_KILL_PASSWORD' => (string) $config['password'],
        ]);
        $this->assertIsResource($process);

        return $process;
    }

    private function needsMariaDb(): void
    {
        if (! $this->isMariaDb()) {
            $this->markTestSkipped('Needs an independent connection to a MariaDB test database.');
        }
    }

    private function isMariaDb(): bool
    {
        return in_array(DB::connection()->getDriverName(), ['mariadb', 'mysql'], true);
    }

    private function other(): PDO
    {
        return $this->other_connection ??= $this->fresh();
    }

    /** A new independent connection to the same test database. */
    private function fresh(): PDO
    {
        $config = config('database.connections.'.config('database.default'));

        return new PDO(
            "mysql:host={$config['host']};port={$config['port']};dbname={$config['database']}",
            $config['username'],
            $config['password'],
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
        );
    }
}
