<?php

namespace Tests\Feature\Availability;

use App\Models\AvailabilityBlock;
use App\Models\AvailabilityRule;
use App\Models\ServiceProvider;
use App\Models\User;
use App\Services\Availability\AvailabilityService;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Availability writes from separate processes and connections (isolated MariaDB
 * only; skipped on SQLite): overlapping rules of one provider never both pass,
 * different providers do not wait for each other, and general closures are
 * serialised on their lock row. Dates are in 2027 so the workers' real clock
 * never sees them as past.
 */
class AvailabilityConcurrencyTest extends TestCase
{
    use DatabaseMigrations;

    private string $startFile = '';

    /** @var list<array{process: resource, pipes: array<int, resource>}> */
    private array $workers = [];

    protected function setUp(): void
    {
        parent::setUp();

        if (! in_array(DB::connection()->getDriverName(), ['mariadb', 'mysql'], true)) {
            $this->markTestSkipped('Needs separate connections to a MariaDB test database.');
        }

        $this->startFile = sys_get_temp_dir().'/anis-avl-race-'.bin2hex(random_bytes(6));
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

        @unlink($this->startFile);

        parent::tearDown();
    }

    public function test_two_overlapping_rules_of_one_provider_never_both_pass(): void
    {
        $provider = ServiceProvider::factory()->create();
        [$first, $second] = [User::factory()->admin()->create(), User::factory()->admin()->create()];

        for ($round = 0; $round < 3; $round++) {
            AvailabilityRule::query()->delete();
            $this->start([
                ['op' => 'rule', 'actor' => $first->id, 'args' => ['provider' => $provider->id, 'data' => $this->rule('10:00', '12:00')]],
                ['op' => 'rule', 'actor' => $second->id, 'args' => ['provider' => $provider->id, 'data' => $this->rule('11:00', '13:00')]],
            ], together: true);
            $outcomes = $this->finish();

            $this->assertEqualsCanonicalizing(['ok', 'refused'], array_column($outcomes, 'result'), json_encode($outcomes, JSON_UNESCAPED_UNICODE));
            $refused = array_values(array_filter($outcomes, fn ($o) => $o['result'] === 'refused'))[0];
            $this->assertSame(['start_time' => AvailabilityService::ERR_OVERLAP], $refused['errors']);
            $this->assertSame(1, AvailabilityRule::query()->count());
        }
    }

    public function test_a_locked_provider_does_not_hold_up_another_provider(): void
    {
        [$busy, $free] = [ServiceProvider::factory()->create(), ServiceProvider::factory()->create()];
        $admin = User::factory()->admin()->create();

        DB::beginTransaction();
        ServiceProvider::query()->whereKey($busy->id)->lockForUpdate()->first();

        $started = microtime(true);
        $this->start([['op' => 'rule', 'actor' => $admin->id, 'args' => ['provider' => $free->id, 'data' => $this->rule('09:00', '10:00')]]]);
        $outcomes = $this->finish();
        DB::commit();

        $this->assertSame(['ok'], array_column($outcomes, 'result'));
        $this->assertLessThan(4.0, microtime(true) - $started, 'It did not wait for the other provider\'s lock.');
    }

    public function test_general_closures_wait_for_the_closures_lock_and_then_pass(): void
    {
        $admin = User::factory()->admin()->create();
        $other = User::factory()->admin()->create();

        DB::beginTransaction();
        DB::table('operation_locks')->where('name', 'closures')->lockForUpdate()->first();

        $this->start([
            ['op' => 'block', 'actor' => $admin->id, 'args' => ['data' => ['start_date' => '2027-01-10', 'end_date' => '2027-01-10', 'reason' => 'إغلاق عام للاختبار الأول.']]],
            ['op' => 'block', 'actor' => $other->id, 'args' => ['data' => ['start_date' => '2027-01-11', 'end_date' => '2027-01-11', 'reason' => 'إغلاق عام للاختبار الثاني.']]],
        ]);
        $this->waitForBlocked('`operation_locks`', 2);
        $this->assertSame(0, AvailabilityBlock::query()->count(), 'Nothing is written while the closures are locked.');
        DB::commit();

        $this->assertSame(['ok', 'ok'], array_column($this->finish(), 'result'));
        $this->assertSame(2, AvailabilityBlock::query()->count());
    }

    /**
     * @return array<string, mixed>
     */
    private function rule(string $start, string $end): array
    {
        return ['weekday' => 0, 'start_time' => $start, 'end_time' => $end, 'delivery_method' => 'remote', 'effective_from' => '2027-01-03', 'effective_to' => null];
    }

    /**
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
                [PHP_BINARY, base_path('tests/Support/availability-race-worker.php'), json_encode($spec, JSON_UNESCAPED_UNICODE)],
                [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
                $pipes,
                base_path(),
            );
            $this->assertIsResource($process);
            $this->workers[] = ['process' => $process, 'pipes' => $pipes];
        }

        if ($together) {
            $deadline = microtime(true) + 30;

            while (DB::table('information_schema.PROCESSLIST')->where('ID', '<>', DB::raw('CONNECTION_ID()'))->where('DB', DB::connection()->getDatabaseName())->count() < count($specs)) {
                if (microtime(true) > $deadline) {
                    $this->fail('The workers did not connect.');
                }

                usleep(20000);
            }

            touch($this->startFile);
        }
    }

    /**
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

        return $outcomes;
    }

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
}
