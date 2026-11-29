<?php

namespace Tests\Feature\Deploy;

use App\Models\User;
use App\Models\WhatsAppSetting;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * T02-01a: deploy/t02-01a-utc-correction.php on an isolated MariaDB holding data
 * identical to the production inventory, written the way production wrote it (the
 * application's UTC strings in a +02:00 session). Skipped on SQLite.
 */
class UtcCorrectionScriptTest extends TestCase
{
    use DatabaseMigrations;

    private const USERS = [
        ['2026-11-22 15:10:56', '2026-11-22 18:11:04'],
        ['2026-11-24 19:55:27', '2026-11-24 19:58:47'],
    ];

    private const CODES = [
        ['2026-11-24 20:04:03', '2026-11-24 20:00:11', '2026-11-24 19:59:04', '2026-11-24 20:00:11'],
        ['2026-11-25 21:17:12', '2026-11-25 21:12:24', '2026-11-25 21:12:12', '2026-11-25 21:12:24'],
    ];

    private const AUDITS = ['2026-11-22 19:06:50', '2026-11-22 19:20:00', '2026-11-22 20:00:00', '2026-11-22 21:00:00', '2026-11-22 22:30:00', '2026-11-22 23:38:54', '2026-11-22 23:39:22'];

    /** @var list<int> */
    private array $users = [];

    protected function setUp(): void
    {
        parent::setUp();

        if (! in_array(DB::connection()->getDriverName(), ['mariadb', 'mysql'], true)) {
            $this->markTestSkipped('The script needs a MariaDB test database.');
        }

        $this->seedAsProductionWroteIt();
    }

    protected function tearDown(): void
    {
        // Like production, the settings row has no database_source_activated_at, and a
        // migration rightly refuses to roll back over such a row: remove the test's row.
        if (in_array(DB::connection()->getDriverName(), ['mariadb', 'mysql'], true)) {
            DB::table('whatsapp_settings')->delete();
        }

        parent::tearDown();
    }

    public function test_the_default_run_only_checks_and_writes_nothing(): void
    {
        $before = $this->instants();

        [$code, $output] = $this->run_script();

        $this->assertSame(0, $code, $output);
        $this->assertStringContainsString('Check only: the data matches the inventory', $output);
        $this->assertSame($before, $this->instants());
    }

    public function test_apply_moves_the_values_back_to_what_the_application_wrote(): void
    {
        $others = $this->otherColumns();

        [$code, $output] = $this->run_script('--apply');

        $this->assertSame(0, $code, $output);
        $this->assertStringContainsString('Corrected. Rows checked one by one; other columns unchanged.', $output);

        // Read in the application's own (UTC) session: exactly the strings it wrote.
        $this->assertSame(self::USERS, DB::table('users')->orderBy('id')->get(['created_at', 'updated_at'])->map(fn ($r) => [$r->created_at, $r->updated_at])->all());
        $this->assertSame(self::CODES, DB::table('one_time_codes')->orderBy('id')->get(['expires_at', 'consumed_at', 'created_at', 'updated_at'])->map(fn ($r) => array_values((array) $r))->all());
        $this->assertSame(self::AUDITS, DB::table('whatsapp_settings_audits')->orderBy('id')->pluck('created_at')->all());

        $setting = DB::table('whatsapp_settings')->first();
        $this->assertSame('2026-11-22 23:38:53.883246', $setting->test_token_status_started_at, 'Fractional seconds kept.');
        $this->assertSame('2026-11-23 01:00:00', $setting->test_token_expires_at);
        $this->assertNull($setting->database_source_activated_at, 'NULL stays NULL.');
        $this->assertNull($setting->production_token_expires_at);
        $this->assertNull(DB::table('users')->whereNotNull('email_verified_at')->value('id'));

        // The stored instant is now the one the application meant.
        $this->assertSame(strtotime('2026-11-22 15:10:56 UTC'), (int) DB::selectOne('SELECT UNIX_TIMESTAMP(created_at) AS e FROM users ORDER BY id LIMIT 1')->e);
        $this->assertSame($others, $this->otherColumns(), 'No other column changed.');
    }

    public function test_a_second_apply_changes_nothing(): void
    {
        $this->assertSame(0, $this->run_script('--apply')[0]);
        $after = $this->instants();

        [$code, $output] = $this->run_script('--apply');

        $this->assertSame(0, $code, $output);
        $this->assertStringContainsString('Already applied', $output);
        $this->assertSame($after, $this->instants());
    }

    public function test_data_that_differs_from_the_inventory_is_refused(): void
    {
        DB::table('whatsapp_settings_audits')->insert(['action' => 'extra', 'created_at' => '2026-11-29 10:00:00']);
        $before = $this->instants();

        [$code, $output] = $this->run_script('--apply');

        $this->assertSame(1, $code, $output);
        $this->assertStringContainsString('REFUSED: the data does not match the inventory', $output);
        $this->assertSame($before, $this->instants());
    }

    public function test_it_refuses_any_environment_other_than_production(): void
    {
        $before = $this->instants();

        [$code, $output] = $this->run_script('--apply', ['APP_ENV' => 'local']);

        $this->assertSame(1, $code, $output);
        $this->assertStringContainsString('runs in production only (environment: local)', $output);
        $this->assertSame($before, $this->instants());
    }

    public function test_in_production_only_the_database_latefcare_anis_is_accepted(): void
    {
        $before = $this->instants();

        [$code, $output] = $this->run_script('--apply', ['APP_ENV' => 'production']);

        $this->assertSame(1, $code, $output);
        $this->assertStringContainsString('the production database must be latefcare_anis (connected to: anes_tmp_', $output);
        $this->assertSame($before, $this->instants());
    }

    public function test_a_row_locked_elsewhere_makes_the_run_stop_without_changes(): void
    {
        $before = $this->instants();
        $config = config('database.connections.'.config('database.default'));
        $other = new \PDO("mysql:host={$config['host']};port={$config['port']};dbname={$config['database']}", $config['username'], $config['password'], [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION]);
        $other->beginTransaction();
        $other->query('SELECT * FROM whatsapp_settings_audits WHERE id = (SELECT MAX(id) FROM whatsapp_settings_audits) FOR UPDATE')->fetchAll();

        $started = microtime(true);
        [$code, $output] = $this->run_script('--apply');
        $elapsed = microtime(true) - $started;
        $other->rollBack();

        $this->assertSame(1, $code, $output);
        $this->assertStringContainsString('the correction was rolled back', $output);
        $this->assertGreaterThanOrEqual(9, $elapsed, 'It waited its 10 s lock wait, then stopped.');
        $this->assertSame($before, $this->instants());

        $this->assertSame(0, $this->run_script('--apply')[0], 'Once the lock is released it applies.');
    }

    public function test_a_column_with_an_automatic_update_is_refused(): void
    {
        DB::statement('ALTER TABLE whatsapp_settings_audits MODIFY created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP');
        $before = $this->instants();

        [$code, $output] = $this->run_script('--apply');

        $this->assertSame(1, $code, $output);
        $this->assertStringContainsString('whatsapp_settings_audits.created_at is not a plain TIMESTAMP column', $output);
        $this->assertSame($before, $this->instants());
    }

    public function test_the_output_shows_dates_and_counts_only(): void
    {
        [, $output] = $this->run_script('--apply');

        foreach (array_merge(
            DB::table('users')->pluck('email')->all(),
            DB::table('users')->pluck('phone')->filter()->all(),
            ['fake-test-token', 'fake-production-token', '123456', 'user_agent', 'ip_address'],
        ) as $private) {
            $this->assertStringNotContainsString((string) $private, $output);
        }
    }

    // --- Helpers ---------------------------------------------------------------------------

    /**
     * The production data, written the way production wrote it: the application's
     * UTC strings in a +02:00 session.
     */
    private function seedAsProductionWroteIt(): void
    {
        foreach (self::USERS as [$created, $updated]) {
            $this->users[] = User::factory()->create()->id;
        }

        $setting = WhatsAppSetting::factory()->create();
        $code = 0;

        DB::statement("SET SESSION time_zone = '+02:00'");

        foreach (self::USERS as $i => [$created, $updated]) {
            DB::table('users')->where('id', $this->users[$i])->update(['email_verified_at' => null, 'created_at' => $created, 'updated_at' => $updated]);
        }

        foreach (self::CODES as $i => [$expires, $consumed, $created, $updated]) {
            DB::table('one_time_codes')->insert([
                'user_id' => $this->users[$i], 'purpose' => 'login', 'code' => (string) (123456 + $code++),
                'expires_at' => $expires, 'consumed_at' => $consumed, 'created_at' => $created, 'updated_at' => $updated,
            ]);
        }

        DB::table('whatsapp_settings')->where('id', $setting->id)->update([
            'database_source_activated_at' => null,
            'created_at' => '2026-11-22 19:06:50', 'updated_at' => '2026-11-22 23:38:54',
            'test_token_expires_at' => '2026-11-23 01:00:00', 'test_token_checked_at' => '2026-11-22 23:38:53',
            'test_token_status_started_at' => '2026-11-22 23:38:53.883246', 'test_token_check_failed_at' => null,
            'production_token_expires_at' => null, 'production_token_checked_at' => null,
            'production_token_status_started_at' => null, 'production_token_check_failed_at' => null,
        ]);

        foreach (self::AUDITS as $at) {
            DB::table('whatsapp_settings_audits')->insert(['action' => 'settings.updated', 'created_at' => $at]);
        }

        DB::statement("SET SESSION time_zone = '+00:00'");
    }

    /**
     * Every stored instant in scope, as epoch seconds (independent of any session zone).
     *
     * @return array<string, list<mixed>>
     */
    private function instants(): array
    {
        $result = [];

        foreach (['users' => ['created_at', 'updated_at'], 'one_time_codes' => ['expires_at', 'consumed_at', 'created_at', 'updated_at'], 'whatsapp_settings' => ['created_at', 'updated_at', 'test_token_status_started_at'], 'whatsapp_settings_audits' => ['created_at']] as $table => $columns) {
            $select = implode(', ', array_map(fn ($c) => "UNIX_TIMESTAMP(`{$c}`) AS `{$c}`", $columns));
            $result[$table] = array_map(fn ($r) => (array) $r, DB::select("SELECT {$select} FROM `{$table}` ORDER BY id"));
        }

        return $result;
    }

    /**
     * Every column outside the corrected ones, per row.
     *
     * @return array<string, list<array<string, mixed>>>
     */
    private function otherColumns(): array
    {
        $skip = ['created_at', 'updated_at', 'email_verified_at', 'expires_at', 'consumed_at', 'invalidated_at', 'database_source_activated_at'];

        return collect(['users', 'one_time_codes', 'whatsapp_settings', 'whatsapp_settings_audits'])->mapWithKeys(fn ($table) => [
            $table => DB::table($table)->orderBy('id')->get()->map(fn ($row) => array_filter((array) $row, fn ($k) => ! in_array($k, $skip, true) && ! str_ends_with($k, '_token_expires_at') && ! str_ends_with($k, '_token_checked_at') && ! str_ends_with($k, '_token_status_started_at') && ! str_ends_with($k, '_token_check_failed_at'), ARRAY_FILTER_USE_KEY))->all(),
        ])->all();
    }

    /**
     * @param  array<string, string>  $env
     * @return array{0: int, 1: string}
     */
    private function run_script(string $option = '', array $env = []): array
    {
        $command = array_values(array_filter([PHP_BINARY, base_path('deploy/t02-01a-utc-correction.php'), $option]));
        $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, base_path(), $env === [] ? null : $env + getenv());
        $output = stream_get_contents($pipes[1]).stream_get_contents($pipes[2]);

        return [proc_close($process), $output];
    }
}
