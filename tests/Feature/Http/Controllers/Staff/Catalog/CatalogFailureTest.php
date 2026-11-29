<?php

namespace Tests\Feature\Http\Controllers\Staff\Catalog;

use App\Http\Controllers\Staff\Catalog\CatalogFailureMessages;
use App\Models\Service;
use App\Models\ServiceProvider;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Testing\TestResponse;
use PDOException;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Support\CatalogTesting;
use Tests\TestCase;

/**
 * SVC-ERR-16 and the missing catalog lock through HTTP: an Arabic message, the
 * submitted input kept, nothing written, no internal detail shown or logged, and
 * programming errors still surfacing as server errors.
 */
class CatalogFailureTest extends TestCase
{
    use CatalogTesting, LazilyRefreshDatabase;

    private const SECRET_REASON = 'سبب خاص بالاختبار لا يظهر في السجل';

    private const LEAKS = ['audit_logs', 'catalog_locks', 'SQLSTATE', 'insert into', 'QueryException', 'disk is full', 'is full', 'PDOException', 'Stack trace'];

    private User $admin;

    private Service $active;

    private Service $inactive;

    private Service $other;

    private ServiceProvider $linked;

    private ServiceProvider $free;

    private int $level;

    private User $account;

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
        $this->level = DB::transactionLevel();
    }

    /**
     * Every write operation of the module, through its route.
     *
     * @return array<string, array{0: string}>
     */
    public static function operations(): array
    {
        return array_combine($names = ['create', 'update', 'activate', 'deactivate', 'move', 'create-profile', 'specialization', 'grant', 'revoke'], array_map(fn ($name) => [$name], $names));
    }

    #[DataProvider('operations')]
    public function test_a_failed_audit_write_shows_the_arabic_message_and_keeps_nothing(string $operation): void
    {
        $before = $this->fullSnapshot();
        $this->failOn('audit_logs', $this->operationalFailure());
        Log::spy();

        [$page, $response] = $this->send($operation);

        $response->assertRedirect($page)->assertSessionHasErrors(['catalog' => CatalogFailureMessages::SAVE_FAILED]);
        $this->assertSame($this->level, DB::transactionLevel(), 'The operation left no transaction open.');
        $this->assertSame($before, $this->fullSnapshot(), 'Nothing of the operation was kept.');

        // The same attempt again, following the redirect to the page the user sees.
        $html = $this->send($operation, follow: true)[1]->assertOk()->assertSee(CatalogFailureMessages::SAVE_FAILED)->getContent();
        $this->assertNoLeak($html);
        $this->assertSame($before, $this->fullSnapshot());

        Log::shouldHaveReceived('error')->twice()->withArgs(function (string $message, array $context) {
            $logged = json_encode([$message, $context], JSON_UNESCAPED_UNICODE);
            $this->assertSame(['exception', 'sqlstate', 'driver_code', 'statement', 'thrown_at', 'operation', 'actor_id', 'failure'], array_keys($context));
            $this->assertSame([QueryException::class, 'HY000', $this->operationalCode(), 'insert audit_logs', 'storage_full'], [$context['exception'], $context['sqlstate'], $context['driver_code'], $context['statement'], $context['failure']]);
            $this->assertMatchesRegularExpression('#^app/(Models/AuditLog|Services/Catalog/\w+)\.php:\d+$#', (string) $context['thrown_at']);

            foreach ([self::SECRET_REASON, 'insert into', 'values', '?', 'خدمة', 'disk'] as $private) {
                $this->assertStringNotContainsString($private, $logged);
            }

            return true;
        });
    }

    public function test_the_submitted_input_is_kept_after_a_failure(): void
    {
        $this->failOn('audit_logs', $this->operationalFailure());

        $this->actingAs($this->admin)->from(route('staff.services.create'))->followingRedirects()
            ->post(route('staff.services.store'), $this->serviceData(['name' => 'خدمة لم تُحفظ (تجريبي)']))
            ->assertOk()->assertSee('value="خدمة لم تُحفظ (تجريبي)"', false);

        $html = $this->actingAs($this->admin)->from(route('staff.services.show', $this->active))->followingRedirects()
            ->post(route('staff.services.deactivate', $this->active), ['form' => 'deactivate', 'reason' => self::SECRET_REASON])
            ->assertOk()->getContent();
        $this->assertMatchesRegularExpression('#<textarea id="deactivate-reason"[^>]*>'.preg_quote(self::SECRET_REASON, '#').'</textarea>#u', $html);
        $this->assertTrue($this->active->fresh()->is_active);
    }

    public function test_an_integrity_error_raised_by_the_engine_stays_a_server_error(): void
    {
        if (DB::connection()->getDriverName() !== 'sqlite') {
            $this->markTestSkipped('The trigger below is SQLite syntax; on MariaDB a trigger (DDL) would commit the test transaction.');
        }

        // A real engine error, not an operational one: SQLITE_CONSTRAINT (19), SQLSTATE 23000.
        DB::statement("CREATE TRIGGER audit_refused BEFORE INSERT ON audit_logs BEGIN SELECT RAISE(ABORT, 'audit refused'); END");
        $before = $this->fullSnapshot();

        $this->actingAs($this->admin)->from(route('staff.services.show', $this->active))
            ->post(route('staff.services.deactivate', $this->active), ['form' => 'deactivate', 'reason' => self::SECRET_REASON])
            ->assertStatus(500)
            ->assertDontSee(CatalogFailureMessages::SAVE_FAILED)
            ->assertDontSee('audit refused');

        $this->assertSame($before, $this->fullSnapshot());
    }

    /**
     * Data, integrity, syntax and other non-operational errors, per driver, including
     * one whose message mentions an operational failure (the message is never used).
     *
     * @return array<string, array{0: string, 1: string, 2: int, 3: string}>
     */
    public static function nonOperationalErrors(): array
    {
        return [
            'mysql data too long' => ['mysql', '22001', 1406, "Data too long for column 'name'"],
            'mysql foreign key' => ['mysql', '23000', 1452, 'Cannot add or update a child row: a foreign key constraint fails'],
            'mysql field without default' => ['mysql', 'HY000', 1364, "Field 'x' doesn't have a default value"],
            'mysql unknown column' => ['mysql', '42S22', 1054, "Unknown column 'x' in 'field list'"],
            'mysql message mentions a lock wait' => ['mysql', '22001', 1406, 'Data too long; value was "Lock wait timeout exceeded; try restarting transaction"'],
            'sqlite generic error' => ['sqlite', 'HY000', 1, 'no such column: x'],
            'sqlite constraint' => ['sqlite', '23000', 19, 'NOT NULL constraint failed: audit_logs.action'],
            'sqlite message mentions a locked database' => ['sqlite', 'HY000', 1, 'near "database is locked": syntax error'],
        ];
    }

    #[DataProvider('nonOperationalErrors')]
    public function test_errors_in_the_data_or_the_code_stay_server_errors(string $driver, string $state, int $code, string $text): void
    {
        if (DB::connection()->getDriverName() !== $driver && ! ($driver === 'mysql' && DB::connection()->getDriverName() === 'mariadb')) {
            $this->markTestSkipped("A {$driver} error code.");
        }

        $before = $this->fullSnapshot();
        $this->failOn('audit_logs', $this->failure($state, $code, $text));

        $this->actingAs($this->admin)->from(route('staff.services.show', $this->active))
            ->post(route('staff.services.deactivate', $this->active), ['form' => 'deactivate', 'reason' => 'سبب كاف للإيقاف المؤقت.'])
            ->assertStatus(500)
            ->assertDontSee(CatalogFailureMessages::SAVE_FAILED);

        $this->assertSame($before, $this->fullSnapshot(), 'Rolled back, and reported as the error it is.');
    }

    public function test_a_missing_lock_row_shows_its_own_message_and_stays_closed(): void
    {
        DB::table('catalog_locks')->delete();
        $before = $this->fullSnapshot();
        Log::spy();

        foreach (['create', 'move'] as $operation) {
            [$page, $response] = $this->send($operation);
            $response->assertRedirect($page)->assertSessionHasErrors(['catalog' => CatalogFailureMessages::CATALOG_NOT_READY]);
            $this->assertNoLeak($this->send($operation, follow: true)[1]->assertOk()->assertSee(CatalogFailureMessages::CATALOG_NOT_READY)->getContent());
        }

        $this->assertSame($before, $this->fullSnapshot(), 'Fail closed: nothing created or reordered.');
        Log::shouldHaveReceived('critical')->times(4);

        // Operations that never need the catalog lock are not affected.
        $this->send('activate')[1]->assertSessionHasNoErrors();
        $this->assertTrue($this->inactive->fresh()->is_active);
    }

    public function test_an_exception_that_is_not_a_database_error_stays_a_server_error(): void
    {
        $before = $this->fullSnapshot();
        $this->failOn('audit_logs', new RuntimeException('A programming mistake.'));

        $this->actingAs($this->admin)->from(route('staff.services.create'))
            ->post(route('staff.services.store'), $this->serviceData(['name' => 'خدمة أخرى (تجريبي)']))
            ->assertStatus(500)
            ->assertDontSee('A programming mistake.');

        $this->assertSame($before, $this->fullSnapshot());
    }

    public function test_the_handling_is_limited_to_the_catalog_controllers(): void
    {
        // Paths are compared with "/" on every platform: on Windows app_path() mixes
        // "\\" and "/" ("...\\app\\Http/Controllers") and the files use "\\".
        $root = $this->slashes(app_path('Http/Controllers')).'/';
        $users = [];
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(app_path('Http/Controllers'), \FilesystemIterator::SKIP_DOTS));

        foreach ($files as $file) {
            if ($file->getExtension() === 'php' && str_contains((string) file_get_contents($file->getPathname()), 'use HandlesCatalogRefusals;')) {
                $path = $this->slashes($file->getPathname());
                $this->assertStringStartsWith($root, $path);
                $users[] = substr($path, strlen($root));
            }
        }

        sort($users);
        $this->assertSame([
            'Staff/Catalog/ServiceController.php',
            'Staff/Catalog/ServiceEligibilityController.php',
            'Staff/Catalog/ServiceOrderController.php',
            'Staff/Catalog/ServiceProviderController.php',
            'Staff/Catalog/ServiceStatusController.php',
        ], $users, 'Only the catalog controllers use the trait.');
    }

    public function test_paths_are_compared_the_same_way_on_windows_and_linux(): void
    {
        $root = $this->slashes('F:\\laragon\\www\\anes\\app\\Http/Controllers').'/';
        $path = $this->slashes('F:\\laragon\\www\\anes\\app\\Http\\Controllers\\Staff\\Catalog\\ServiceController.php');

        $this->assertSame('F:/laragon/www/anes/app/Http/Controllers/', $root);
        $this->assertSame('Staff/Catalog/ServiceController.php', substr($path, strlen($root)));
        $this->assertSame('/var/www/anes/app/Http/Controllers/Staff/Catalog/ServiceController.php', $this->slashes('/var/www/anes/app/Http/Controllers/Staff/Catalog/ServiceController.php'));
    }

    // --- Helpers ---------------------------------------------------------------------------

    private function slashes(string $path): string
    {
        return str_replace('\\', '/', $path);
    }

    /**
     * @return array{0: string, 1: TestResponse}
     */
    private function send(string $operation, bool $follow = false): array
    {
        $service = route('staff.services.show', $this->active);
        $provider = route('staff.providers.show', $this->free);
        $as = fn (string $page) => $follow ? $this->actingAs($this->admin)->from($page)->followingRedirects() : $this->actingAs($this->admin)->from($page);

        return match ($operation) {
            'create' => [$page = route('staff.services.create'), $as($page)->post(route('staff.services.store'), $this->serviceData(['name' => 'خدمة جديدة (تجريبي)']))],
            'update' => [$page = route('staff.services.edit', $this->active), $as($page)->put(route('staff.services.update', $this->active), $this->serviceData(['name' => 'خدمة مفعلة (تجريبي)', 'duration_minutes' => 60]))],
            'activate' => [$page = route('staff.services.show', $this->inactive), $as($page)->post(route('staff.services.activate', $this->inactive), ['form' => 'activate'])],
            'deactivate' => [$service, $as($service)->post(route('staff.services.deactivate', $this->active), ['form' => 'deactivate', 'reason' => self::SECRET_REASON])],
            'move' => [$page = route('staff.services.index'), $as($page)->post(route('staff.services.move', $this->other), ['direction' => 'up'])],
            'create-profile' => [$page = route('staff.providers.create'), $as($page)->post(route('staff.providers.store'), ['user_id' => $this->account->id, 'specialization' => 'إرشاد'])],
            'specialization' => [$provider, $as($provider)->put(route('staff.providers.update', $this->free), ['specialization' => 'تخصص جديد'])],
            'grant' => [$provider, $as($provider)->post(route('staff.eligibilities.store'), ['form' => 'grant', 'service_id' => $this->other->id, 'service_provider_id' => $this->free->id])],
            'revoke' => [$service, $as($service)->delete(route('staff.eligibilities.destroy', [$this->active, $this->linked]), ['form' => 'revoke-'.$this->linked->id, 'reason' => self::SECRET_REASON])],
        };
    }

    /**
     * Throw $failure when the operation writes to $table: the last statement of every
     * catalog operation is its audit entry, so the operation's own writes are done.
     */
    private function failOn(string $table, \Throwable $failure): void
    {
        DB::connection()->beforeExecuting(function (string $query) use ($table, $failure) {
            if (str_starts_with(strtolower(ltrim($query)), 'insert') && str_contains($query, $table)) {
                throw $failure instanceof PDOException
                    ? new QueryException(DB::getDefaultConnection(), $query, [], $failure)
                    : $failure;
            }
        });
    }

    /**
     * A failure of the database itself (full storage), not of the data or the code.
     * Not a lock wait or a deadlock: inside the test's own transaction Laravel turns
     * those into DeadlockException. Real lock waits are tested without an outer
     * transaction in CatalogFailureTopLevelTest.
     */
    private function operationalFailure(): PDOException
    {
        return DB::connection()->getDriverName() === 'sqlite'
            ? $this->failure('HY000', 13, 'database or disk is full')
            : $this->failure('HY000', 1114, "The table 'audit_logs' is full");
    }

    private function operationalCode(): int
    {
        return DB::connection()->getDriverName() === 'sqlite' ? 13 : 1114;
    }

    private function failure(string $state, int $code, string $text): PDOException
    {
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

    private function assertNoLeak(string $html): void
    {
        foreach (self::LEAKS as $leak) {
            $this->assertStringNotContainsString($leak, $html, "Leak: {$leak} :: ".mb_substr($html, max(0, (int) strpos($html, $leak) - 200), 400));
        }
    }
}
