<?php

namespace Tests\Feature\Auth;

use App\CodePurpose;
use App\Models\OneTimeCode;
use App\Models\OtpGuard;
use App\Models\User;
use App\Services\Auth\OtpLimiter;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The sign-in code limits under real concurrency (PND-AUTH-01: "applied atomically, and
 * not passed by parallel requests"), on an isolated MariaDB test database. Each request
 * runs in its own PHP process with its own connection (tests/Support/otp-race-worker.php),
 * all released together. Skipped on SQLite, which has no second connection and no row locks.
 */
class OtpLimiterConcurrencyTest extends TestCase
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

        $this->startFile = sys_get_temp_dir().'/anis-otp-race-'.bin2hex(random_bytes(6));
    }

    protected function tearDown(): void
    {
        foreach ($this->workers as $worker) {
            proc_terminate($worker['process']);
            proc_close($worker['process']);
        }

        if ($this->startFile !== '') {
            @unlink($this->startFile);
        }

        parent::tearDown();
    }

    public function test_parallel_requests_never_pass_the_daily_limit(): void
    {
        $subject = app(OtpLimiter::class)->subjectFor(CodePurpose::Login, '966500000001');

        $this->race(array_fill(0, 14, ['op' => 'reserve', 'subject' => $subject]));
        $values = array_column($this->finish(), 'value');

        $this->assertSame(10, count(array_filter($values)), 'Exactly the daily limit is granted.');
        $this->assertSame(10, DB::table('otp_guard_events')->where('kind', 'issue')->count());
        $this->assertSame(1, OtpGuard::query()->count(), 'One guard row per subject, even created in parallel.');
    }

    public function test_parallel_wrong_codes_kill_the_code_once(): void
    {
        $code = OneTimeCode::factory()->for(User::factory()->patient())->create(['failed_attempts' => 2]);

        $this->race(array_fill(0, 6, ['op' => 'wrong', 'code' => $code->id]));
        $values = array_column($this->finish(), 'value');

        $this->assertSame(1, count(array_filter($values)), 'Only one request is told it killed the code.');
        $code->refresh();
        $this->assertSame(5, $code->failed_attempts);
        $this->assertSame(OneTimeCode::TOO_MANY_ATTEMPTS, $code->invalidation_reason);
    }

    public function test_parallel_strikes_escalate_the_lock_step_by_step(): void
    {
        $subject = app(OtpLimiter::class)->subjectFor(CodePurpose::Login, '966500000002');

        $this->race(array_fill(0, 6, ['op' => 'strike', 'subject' => $subject]));
        $locks = array_values(array_filter(array_column($this->finish(), 'value')));
        sort($locks);

        $this->assertSame([900, 3600], $locks, 'The third and the sixth strike lock, one step each.');
        $this->assertSame(2, OtpGuard::query()->sole()->level);
    }

    /**
     * Start the workers and release them together.
     *
     * @param  list<array<string, mixed>>  $specs
     */
    private function race(array $specs): void
    {
        @unlink($this->startFile);

        foreach ($specs as $spec) {
            $spec['start_file'] = $this->startFile;
            $process = proc_open(
                [PHP_BINARY, base_path('tests/Support/otp-race-worker.php'), json_encode($spec)],
                [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
                $pipes,
                base_path(),
            );
            $this->assertIsResource($process);
            $this->workers[] = ['process' => $process, 'pipes' => $pipes];
        }

        $deadline = microtime(true) + 30;

        while (DB::table('information_schema.PROCESSLIST')->where('ID', '<>', DB::raw('CONNECTION_ID()'))->where('DB', DB::connection()->getDatabaseName())->count() < count($specs)) {
            if (microtime(true) > $deadline) {
                $this->fail('Expected '.count($specs).' worker connections.');
            }

            usleep(20000);
        }

        touch($this->startFile);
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
            $this->assertSame('ok', $outcome['result'], json_encode($outcome));
            $outcomes[] = $outcome;
        }

        $this->workers = [];

        return $outcomes;
    }
}
