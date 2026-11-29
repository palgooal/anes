<?php

namespace Tests\Feature\Catalog;

use App\AccountStatus;
use App\AuditAction;
use App\Models\AuditLog;
use App\Models\Service;
use App\Models\ServiceProvider;
use App\Models\User;
use App\UserRole;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Tests\Support\CatalogTesting;
use Tests\TestCase;

/**
 * Real concurrency of the service catalog on an isolated MariaDB test database
 * (REV-TD-04, docs/03-design/ANIS-SERVICES-002.md 4 and 9). Each operation runs in
 * its own PHP process with its own connection (tests/Support/catalog-race-worker.php),
 * and every transaction commits. The test's own connection holds locks or makes
 * uncommitted changes to force a given interleaving. Skipped on SQLite, whose
 * in-memory database has no second connection and no row locks.
 */
class CatalogConcurrencyTest extends TestCase
{
    use CatalogTesting, DatabaseMigrations;

    private const DUPLICATE_NAME = ['name' => 'يوجد خدمة بهذا الاسم.'];

    private const NOT_AUTHORIZED = ['catalog' => 'لم تعد لديك صلاحية إدارة الخدمات.'];

    private User $admin;

    private string $startFile = '';

    /** @var list<array{process: resource, pipes: array<int, resource>}> */
    private array $workers = [];

    protected function setUp(): void
    {
        parent::setUp();

        if (! in_array(DB::connection()->getDriverName(), ['mariadb', 'mysql'], true)) {
            $this->markTestSkipped('Needs separate connections to a MariaDB test database.');
        }

        $this->admin = $this->admin();
        $this->startFile = sys_get_temp_dir().'/anis-race-'.bin2hex(random_bytes(6));
    }

    protected function tearDown(): void
    {
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }

        foreach ($this->workers as $worker) {
            proc_terminate($worker['process']);
            proc_close($worker['process']);
        }

        if ($this->startFile !== '') {
            @unlink($this->startFile);
        }

        parent::tearDown();
    }

    // --- (1) Creating on an empty catalog --------------------------------------------------

    public function test_two_creations_on_an_empty_catalog_wait_for_the_catalog_lock(): void
    {
        $this->assertSame(0, Service::query()->count());

        DB::beginTransaction();
        DB::table('catalog_locks')->where('name', 'services')->lockForUpdate()->first();

        $this->start([
            $this->create('خدمة أولى (تجريبي)'),
            $this->create('خدمة ثانية (تجريبي)'),
        ]);
        $this->waitForBlocked('`catalog_locks`', 2);
        $this->assertSame(0, Service::query()->count(), 'Nothing is written while the catalog is locked.');
        DB::commit();

        $this->assertOutcomes(['ok', 'ok'], $this->finish());
        $this->assertSame([1, 2], Service::query()->orderBy('sort_order')->pluck('sort_order')->all());
        $this->assertSame(
            Service::query()->orderBy('id')->pluck('sort_order')->all(),
            AuditLog::query()->where('action', AuditAction::ServiceCreated)->orderBy('subject_id')->get()->map(fn ($entry) => $entry->changes['sort_order']['new'])->all(),
        );
    }

    public function test_simultaneous_creations_keep_the_order_contiguous(): void
    {
        // One administrator per worker: a shared actor row would serialise them by itself.
        $admins = [$this->admin, $this->admin(), $this->admin(), $this->admin()];

        foreach (range(1, 3) as $round) {
            $this->start(array_map(fn ($n) => $this->create("خدمة {$round}-{$n} (تجريبي)", actor: $admins[$n - 1]), range(1, 4)), together: true);
            $this->assertOutcomes(['ok', 'ok', 'ok', 'ok'], $this->finish());
        }

        $this->assertSame(range(1, 12), Service::query()->orderBy('sort_order')->pluck('sort_order')->all());
        $this->assertSame(12, AuditLog::query()->where('action', AuditAction::ServiceCreated)->count());
    }

    // --- (2) Names equal after normalisation ---------------------------------------------

    public function test_simultaneous_creations_with_the_same_name_keep_one(): void
    {
        $other = $this->admin();

        foreach ([['Race Service', '  race   SERVICE '], ['خدمة السباق', "خدمة\u{00A0} السباق  "]] as [$first, $second]) {
            $this->start([$this->create($first), $this->create($second, actor: $other)], together: true);
            $outcomes = $this->finish();

            $this->assertEqualsCanonicalizing(['ok', 'refused'], array_column($outcomes, 'result'));
            $this->assertSame(self::DUPLICATE_NAME, $this->refusal($outcomes));
            $this->assertSame(1, Service::query()->where('name_key', Service::nameKey($first))->count());
        }

        $this->assertSame(2, AuditLog::query()->count(), 'One entry per created service.');
    }

    public function test_a_rename_losing_on_the_unique_index_is_a_refusal(): void
    {
        $first = $this->createService($this->admin, ['name' => 'خدمة أ (تجريبي)']);
        $second = $this->createService($this->admin, ['name' => 'خدمة ب (تجريبي)']);
        $auditBefore = AuditLog::query()->count();

        // Another connection takes the name without committing: the rename passes the
        // read check, then waits on the unique index entry, then loses.
        DB::beginTransaction();
        DB::table('services')->where('id', $second->id)->update(['name' => 'خدمة المنافسة', 'name_key' => Service::nameKey('خدمة المنافسة')]);

        $this->start([$this->worker('update', ['service' => $first->id, 'data' => $this->serviceData(['name' => 'خدمة  المنافسة'])])]);
        $this->waitForBlocked('update `services`', 1);
        DB::commit();

        $outcomes = $this->finish();
        $this->assertSame(self::DUPLICATE_NAME, $this->refusal($outcomes));
        $this->assertSame('خدمة أ (تجريبي)', $first->fresh()->name);
        $this->assertSame($auditBefore, AuditLog::query()->count());
    }

    // --- (3) Creating and reordering together ---------------------------------------------

    public function test_creating_and_reordering_together_keep_one_consistent_order(): void
    {
        $services = collect(range(1, 3))->map(fn ($n) => $this->createService($this->admin, ['name' => "خدمة {$n} (تجريبي)"]));

        foreach (range(1, 2) as $round) {
            DB::beginTransaction();
            DB::table('catalog_locks')->where('name', 'services')->lockForUpdate()->first();

            $this->start([
                $this->create("خدمة جديدة {$round} (تجريبي)"),
                $this->worker('move', ['service' => $services[2]->id, 'direction' => 'up']),
                $this->worker('move', ['service' => $services[0]->id, 'direction' => 'down']),
            ]);
            $this->waitForBlocked('`catalog_locks`', 3);
            DB::commit();

            // A move may be refused when the earlier operations left the service at the
            // edge: a correct refusal under the lock, never an error.
            $outcomes = $this->finish();
            $this->assertSame('ok', $outcomes[0]['result']);

            foreach (array_slice($outcomes, 1) as $outcome) {
                $this->assertContains($outcome['result'], ['ok', 'refused'], json_encode($outcome, JSON_UNESCAPED_UNICODE));
                $this->assertTrue($outcome['result'] === 'ok' || array_keys($outcome['errors']) === ['direction']);
            }
        }

        $this->assertSame(range(1, 5), Service::query()->orderBy('sort_order')->pluck('sort_order')->all());
        $this->assertAuditReplaysTheOrder($services->pluck('id')->all());
    }

    // --- (4) Two profiles for one account -------------------------------------------------

    public function test_simultaneous_profiles_for_one_account_keep_one(): void
    {
        $other = $this->admin();

        foreach (range(1, 3) as $round) {
            $account = User::factory()->create();

            $this->start([
                $this->worker('create-profile', ['account' => $account->id, 'specialization' => 'إرشاد أول']),
                $this->worker('create-profile', ['account' => $account->id, 'specialization' => 'إرشاد ثان'], actor: $other),
            ], together: true);
            $outcomes = $this->finish();

            $this->assertEqualsCanonicalizing(['ok', 'refused'], array_column($outcomes, 'result'));
            $this->assertSame(['user_id' => 'لهذا الحساب ملف مقدم خدمة.'], $this->refusal($outcomes));
            $this->assertSame(1, ServiceProvider::query()->where('user_id', $account->id)->count());
        }

        $this->assertSame(3, AuditLog::query()->where('action', AuditAction::ProviderCreated)->count());
    }

    public function test_a_profile_created_elsewhere_while_waiting_is_seen_under_lock(): void
    {
        $account = User::factory()->create();

        // Inserting the profile takes a shared lock on the account row (foreign key),
        // so the operation waits on it, then sees the committed profile.
        DB::beginTransaction();
        DB::table('service_providers')->insert(['user_id' => $account->id, 'specialization' => 'إرشاد', 'created_at' => now(), 'updated_at' => now()]);

        $this->start([$this->worker('create-profile', ['account' => $account->id, 'specialization' => 'إرشاد آخر'])]);
        $this->waitForBlocked('`users`', 1);
        DB::commit();

        $this->assertSame(['user_id' => 'لهذا الحساب ملف مقدم خدمة.'], $this->refusal($this->finish()));
        $this->assertSame(0, AuditLog::query()->where('action', AuditAction::ProviderCreated)->count());
    }

    // --- (5) Two identical links ----------------------------------------------------------

    public function test_simultaneous_identical_links_keep_one(): void
    {
        $other = $this->admin();

        foreach (range(1, 3) as $round) {
            $service = $this->createService($this->admin, ['name' => "خدمة {$round} (تجريبي)"]);
            $profile = $this->providers()->createProfile($this->admin, User::factory()->create(), 'إرشاد');

            $this->start([
                $this->worker('grant', ['service' => $service->id, 'profile' => $profile->id]),
                $this->worker('grant', ['service' => $service->id, 'profile' => $profile->id], actor: $other),
            ], together: true);
            $outcomes = $this->finish();

            $this->assertEqualsCanonicalizing(['ok', 'refused'], array_column($outcomes, 'result'));
            $this->assertSame(['service_provider_id' => 'مقدم الخدمة مرتبط بهذه الخدمة.'], $this->refusal($outcomes));
            $this->assertSame(1, $service->providers()->count());
        }

        $this->assertSame(3, AuditLog::query()->where('action', AuditAction::EligibilityGranted)->count());
    }

    public function test_a_link_created_elsewhere_while_waiting_is_seen_under_lock(): void
    {
        $service = $this->createService($this->admin);
        $profile = $this->providers()->createProfile($this->admin, User::factory()->create(), 'إرشاد');

        DB::beginTransaction();
        DB::table('service_eligibilities')->insert(['service_id' => $service->id, 'service_provider_id' => $profile->id, 'created_at' => now()]);

        $this->start([$this->worker('grant', ['service' => $service->id, 'profile' => $profile->id])]);
        $this->waitForBlocked('`services`', 1);
        DB::commit();

        $this->assertSame(['service_provider_id' => 'مقدم الخدمة مرتبط بهذه الخدمة.'], $this->refusal($this->finish()));
        $this->assertSame(0, AuditLog::query()->where('action', AuditAction::EligibilityGranted)->count());
    }

    // --- (6) The provider's account changes during the operation ----------------------------

    public function test_a_provider_suspended_during_a_grant_is_refused(): void
    {
        $service = $this->createService($this->admin);
        $profile = $this->providers()->createProfile($this->admin, User::factory()->create(), 'إرشاد');

        DB::beginTransaction();
        DB::table('users')->where('id', $profile->user_id)->update(['status' => AccountStatus::Suspended->value]);

        $this->start([$this->worker('grant', ['service' => $service->id, 'profile' => $profile->id])]);
        $this->waitForBlocked('`users`', 1);
        DB::commit();

        $this->assertSame(['service_provider_id' => 'حساب مقدم الخدمة غير نشط.'], $this->refusal($this->finish()));
        $this->assertSame(0, $service->providers()->count());
        $this->assertSame(0, AuditLog::query()->where('action', AuditAction::EligibilityGranted)->count());
    }

    public function test_a_role_changed_during_profile_creation_is_refused(): void
    {
        $account = User::factory()->create();

        DB::beginTransaction();
        DB::table('users')->where('id', $account->id)->update(['role' => UserRole::Medical->value]);

        $this->start([$this->worker('create-profile', ['account' => $account->id, 'specialization' => 'إرشاد'])]);
        $this->waitForBlocked('`users`', 1);
        DB::commit();

        $this->assertSame(['user_id' => 'هذا الدور غير مؤهل لتقديم الخدمات حاليًا.'], $this->refusal($this->finish()));
        $this->assertSame(0, ServiceProvider::query()->count());
    }

    public function test_a_change_rolled_back_elsewhere_does_not_refuse(): void
    {
        $service = $this->createService($this->admin);
        $profile = $this->providers()->createProfile($this->admin, User::factory()->create(), 'إرشاد');

        DB::beginTransaction();
        DB::table('users')->where('id', $profile->user_id)->update(['status' => AccountStatus::Suspended->value]);

        $this->start([$this->worker('grant', ['service' => $service->id, 'profile' => $profile->id])]);
        $this->waitForBlocked('`users`', 1);
        DB::rollBack();

        $this->assertOutcomes(['ok'], $this->finish());
        $this->assertSame(1, $service->providers()->count());
    }

    // --- (7) The administrator changes during the operation ---------------------------------

    public function test_an_administrator_suspended_during_an_operation_is_refused(): void
    {
        $service = $this->createService($this->admin);
        $this->manager()->activate($this->admin, $service);
        $auditBefore = AuditLog::query()->count();

        DB::beginTransaction();
        DB::table('users')->where('id', $this->admin->id)->update(['status' => AccountStatus::Suspended->value]);

        $this->start([$this->worker('deactivate', ['service' => $service->id, 'reason' => 'سبب كاف للإيقاف المؤقت.'])]);
        $this->waitForBlocked('`users`', 1);
        DB::commit();

        $this->assertSame(self::NOT_AUTHORIZED, $this->refusal($this->finish()));
        $this->assertTrue($service->fresh()->is_active);
        $this->assertSame($auditBefore, AuditLog::query()->count());
    }

    public function test_an_administrator_whose_role_changes_during_a_creation_is_refused(): void
    {
        DB::beginTransaction();
        DB::table('users')->where('id', $this->admin->id)->update(['role' => UserRole::Guide->value]);

        $this->start([$this->create('خدمة بعد تغيير الدور (تجريبي)')]);
        $this->waitForBlocked('`users`', 1);
        DB::commit();

        $this->assertSame(self::NOT_AUTHORIZED, $this->refusal($this->finish()));
        $this->assertSame(0, Service::query()->count());
        $this->assertSame(0, AuditLog::query()->count());
    }

    // --- (8) Old and new values in the audit log ------------------------------------------

    public function test_simultaneous_edits_record_a_consistent_chain_of_values(): void
    {
        $service = $this->createService($this->admin, ['duration_minutes' => 30]);
        $this->manager()->activate($this->admin, $service);

        DB::beginTransaction();
        DB::table('services')->where('id', $service->id)->lockForUpdate()->first();

        $this->start([
            $this->worker('update', ['service' => $service->id, 'data' => $this->serviceData(['duration_minutes' => 60])]),
            $this->worker('update', ['service' => $service->id, 'data' => $this->serviceData(['duration_minutes' => 90])]),
            $this->worker('deactivate', ['service' => $service->id, 'reason' => 'إيقاف مؤقت للمراجعة.']),
            $this->worker('deactivate', ['service' => $service->id, 'reason' => 'إيقاف مؤقت آخر للمراجعة.']),
        ]);
        $this->waitForBlocked('for update', 4);
        DB::commit();

        $outcomes = $this->finish();
        $this->assertSame(['ok', 'ok'], array_column(array_slice($outcomes, 0, 2), 'result'));
        $this->assertEqualsCanonicalizing(['ok', 'refused'], array_column(array_slice($outcomes, 2), 'result'));
        $this->assertSame(['catalog' => 'الخدمة موقوفة مسبقًا.'], $this->refusal(array_slice($outcomes, 2)));

        $durations = AuditLog::query()->where('action', AuditAction::ServiceUpdated)->orderBy('id')->get()->map(fn ($entry) => $entry->changes['duration_minutes'])->all();
        $this->assertCount(2, $durations);
        $this->assertSame(30, $durations[0]['old']);
        $this->assertSame($durations[0]['new'], $durations[1]['old'], 'The second edit saw the first one committed.');
        $this->assertSame($durations[1]['new'], $service->fresh()->duration_minutes);

        $deactivations = AuditLog::query()->where('action', AuditAction::ServiceDeactivated)->get();
        $this->assertCount(1, $deactivations);
        $this->assertSame(['is_active' => ['old' => true, 'new' => false]], $deactivations[0]->changes);
        $this->assertFalse($service->fresh()->is_active);
    }

    // --- (9) A failed audit write leaves nothing ------------------------------------------

    public function test_a_failed_audit_write_rolls_the_whole_operation_back(): void
    {
        // Separate actors and rows, so the four operations only meet at the audit table.
        [$first, $second, $third, $fourth] = [$this->admin, $this->admin(), $this->admin(), $this->admin()];
        $active = $this->createService($first, ['name' => 'خدمة مفعلة (تجريبي)']);
        $this->manager()->activate($first, $active);
        $target = $this->createService($first, ['name' => 'خدمة للربط (تجريبي)']);
        $linked = $this->providers()->createProfile($first, User::factory()->create(), 'إرشاد');
        $edited = $this->providers()->createProfile($first, User::factory()->create(), 'إرشاد');
        $before = $this->fullSnapshot();

        // Block every insert into audit_logs (a locking read of the whole table locks its
        // end), and give the workers a 1 s lock wait: the audit insert, written last in
        // each operation, fails on the engine after the operation's own writes.
        DB::beginTransaction();
        DB::table('audit_logs')->lockForUpdate()->get();

        $this->start([
            $this->create('خدمة لن تُحفظ (تجريبي)', lockWait: 1, actor: $first),
            $this->worker('deactivate', ['service' => $active->id, 'reason' => 'سبب كاف للإيقاف المؤقت.'], lockWait: 1, actor: $second),
            $this->worker('grant', ['service' => $target->id, 'profile' => $linked->id], lockWait: 1, actor: $third),
            $this->worker('specialization', ['profile' => $edited->id, 'specialization' => 'تخصص لن يُحفظ'], lockWait: 1, actor: $fourth),
        ], together: true);
        $outcomes = $this->finish();
        DB::rollBack();

        foreach ($outcomes as $outcome) {
            $this->assertSame('error', $outcome['result'], json_encode($outcome, JSON_UNESCAPED_UNICODE));
            $this->assertStringContainsString('Lock wait timeout exceeded', $outcome['message']);
            $this->assertStringContainsString('insert into `audit_logs`', $outcome['message']);
        }

        $this->assertSame($before, $this->fullSnapshot(), 'Nothing of the four operations was kept.');
    }

    // --- Lock order ------------------------------------------------------------------------

    public function test_mixed_simultaneous_operations_cause_no_deadlock(): void
    {
        $services = collect(range(1, 3))->map(fn ($n) => $this->createService($this->admin, ['name' => "خدمة {$n} (تجريبي)"]));
        $profiles = collect(range(1, 2))->map(fn () => $this->providers()->createProfile($this->admin, User::factory()->create(), 'إرشاد'));
        $this->providers()->grant($this->admin, $services[0], $profiles[0]);
        $deadlocks = $this->deadlocks();

        foreach (range(1, 2) as $round) {
            $this->start([
                $this->create("خدمة مزدحمة {$round} (تجريبي)"),
                $this->worker('move', ['service' => $services[1]->id, 'direction' => $round === 1 ? 'up' : 'down']),
                $this->worker('update', ['service' => $services[0]->id, 'data' => $this->serviceData(['name' => 'خدمة 1 (تجريبي)', 'duration_minutes' => 30 + 15 * $round])]),
                $this->worker('activate', ['service' => $services[2]->id]),
                $this->worker('grant', ['service' => $services[1]->id, 'profile' => $profiles[$round - 1]->id]),
                $this->worker('grant', ['service' => $services[2]->id, 'profile' => $profiles[1]->id]),
                $this->worker('revoke', ['service' => $services[0]->id, 'profile' => $profiles[0]->id, 'reason' => 'سبب الإزالة في الاختبار.']),
                $this->worker('specialization', ['profile' => $profiles[1]->id, 'specialization' => "تخصص {$round}"]),
                $this->worker('create-profile', ['account' => User::factory()->create()->id, 'specialization' => 'إرشاد']),
            ], together: true);

            foreach ($this->finish() as $outcome) {
                $this->assertNotSame('error', $outcome['result'], json_encode($outcome, JSON_UNESCAPED_UNICODE));
            }
        }

        $this->assertSame(0, $this->deadlocks() - $deadlocks, 'The approved lock order leaves no deadlock.');
        $this->assertSame(range(1, 5), Service::query()->orderBy('sort_order')->pluck('sort_order')->all());
    }

    // --- Helpers ---------------------------------------------------------------------------

    /**
     * @return array<string, mixed>
     */
    private function create(string $name, ?int $lockWait = null, ?User $actor = null): array
    {
        return $this->worker('create', ['data' => $this->serviceData(['name' => $name])], $lockWait, $actor);
    }

    /**
     * @param  array<string, mixed>  $args
     * @return array<string, mixed>
     */
    private function worker(string $op, array $args, ?int $lockWait = null, ?User $actor = null): array
    {
        return array_filter(['op' => $op, 'actor' => ($actor ?? $this->admin)->id, 'args' => $args, 'lock_wait_timeout' => $lockWait], fn ($value) => $value !== null);
    }

    /**
     * Start one process per operation. With $together, all of them connect first
     * and then start at the same signal.
     *
     * @param  list<array<string, mixed>>  $specs
     */
    private function start(array $specs, bool $together = false): void
    {
        @unlink($this->startFile);

        foreach ($specs as $spec) {
            if ($together) {
                $spec['start_file'] = $this->startFile;
            }

            $process = proc_open(
                [PHP_BINARY, base_path('tests/Support/catalog-race-worker.php'), json_encode($spec, JSON_UNESCAPED_UNICODE)],
                [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
                $pipes,
                base_path(),
            );
            $this->assertIsResource($process);
            $this->workers[] = ['process' => $process, 'pipes' => $pipes];
        }

        if ($together) {
            $this->waitForConnections(count($specs));
            touch($this->startFile);
        }
    }

    /**
     * Wait for every worker, in start order.
     *
     * @return list<array<string, mixed>>
     */
    private function finish(): array
    {
        $outcomes = [];

        foreach ($this->workers as $worker) {
            $output = stream_get_contents($worker['pipes'][1]);
            $errors = stream_get_contents($worker['pipes'][2]);
            proc_close($worker['process']);

            $lines = array_values(array_filter(explode(PHP_EOL, trim((string) $output))));
            $outcome = json_decode((string) end($lines), true);
            $this->assertIsArray($outcome, 'Worker output: '.$output.$errors);
            $outcomes[] = $outcome;
        }

        $this->workers = [];
        @unlink($this->startFile);

        return $outcomes;
    }

    /**
     * Wait until $count other connections run a query containing $fragment, i.e. are
     * blocked on a lock this test holds.
     */
    private function waitForBlocked(string $fragment, int $count): void
    {
        $deadline = microtime(true) + 20;

        do {
            $waiting = DB::table('information_schema.PROCESSLIST')
                ->where('ID', '<>', DB::raw('CONNECTION_ID()'))
                ->where('INFO', 'like', '%'.$fragment.'%')
                ->count();

            if ($waiting >= $count) {
                return;
            }

            usleep(20000);
        } while (microtime(true) < $deadline);

        $this->fail("Expected {$count} connections waiting on {$fragment}, saw {$waiting}.");
    }

    private function waitForConnections(int $count): void
    {
        $deadline = microtime(true) + 30;

        while (DB::table('information_schema.PROCESSLIST')->where('ID', '<>', DB::raw('CONNECTION_ID()'))->where('DB', DB::connection()->getDatabaseName())->count() < $count) {
            if (microtime(true) > $deadline) {
                $this->fail("Expected {$count} worker connections.");
            }

            usleep(20000);
        }
    }

    /**
     * @param  list<string>  $expected
     * @param  list<array<string, mixed>>  $outcomes
     */
    private function assertOutcomes(array $expected, array $outcomes): void
    {
        $this->assertSame($expected, array_column($outcomes, 'result'), json_encode($outcomes, JSON_UNESCAPED_UNICODE));
    }

    /**
     * The errors of the only refused outcome.
     *
     * @param  list<array<string, mixed>>  $outcomes
     * @return array<string, string>
     */
    private function refusal(array $outcomes): array
    {
        $refused = array_values(array_filter($outcomes, fn ($outcome) => $outcome['result'] === 'refused'));
        $this->assertCount(1, $refused, json_encode($outcomes, JSON_UNESCAPED_UNICODE));

        return $refused[0]['errors'];
    }

    /**
     * Replay the audit entries in order: every reorder must start from the order
     * left by the entries before it, and the last one must match the database.
     *
     * @param  list<int>  $initial
     */
    private function assertAuditReplaysTheOrder(array $initial): void
    {
        $order = $initial;
        $entries = AuditLog::query()->whereIn('action', [AuditAction::ServiceCreated, AuditAction::ServiceReordered])
            ->where('subject_id', '>', 0)->orderBy('id')->get()
            ->filter(fn ($entry) => $entry->action === AuditAction::ServiceReordered || ! in_array($entry->subject_id, $initial, true));

        foreach ($entries as $entry) {
            if ($entry->action === AuditAction::ServiceCreated) {
                $this->assertSame(count($order) + 1, $entry->changes['sort_order']['new']);
                $order[] = $entry->subject_id;

                continue;
            }

            $this->assertSame($order, $entry->changes['order']['old'], 'A reorder started from the order it saw under lock.');
            $order = $entry->changes['order']['new'];
        }

        $this->assertSame($order, Service::query()->orderBy('sort_order')->pluck('id')->all());
    }

    private function deadlocks(): int
    {
        return (int) DB::selectOne("SHOW GLOBAL STATUS LIKE 'Innodb_deadlocks'")->Value;
    }
}
