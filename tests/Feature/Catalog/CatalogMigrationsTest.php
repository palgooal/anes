<?php

namespace Tests\Feature\Catalog;

use Illuminate\Database\Schema\Builder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * The catalog migrations apply, roll back and re-apply cleanly. They run on a
 * temporary SQLite file of their own, never on the suite's database or any real one.
 */
class CatalogMigrationsTest extends TestCase
{
    private const CONNECTION = 'catalog_migrations_test';

    private const TABLES = ['services', 'service_providers', 'service_eligibilities', 'audit_logs', 'catalog_locks'];

    private string $directory;

    protected function setUp(): void
    {
        parent::setUp();

        $this->directory = sys_get_temp_dir().'/anis-catalog-migrations-'.bin2hex(random_bytes(6));
        mkdir($this->directory);
        touch($this->directory.'/database.sqlite');

        config(['database.connections.'.self::CONNECTION => [
            'driver' => 'sqlite',
            'database' => $this->directory.'/database.sqlite',
            'prefix' => '',
            'foreign_key_constraints' => true,
        ]]);
    }

    protected function tearDown(): void
    {
        DB::purge(self::CONNECTION);
        // Release every PDO handle before deleting the file (required on Windows).
        gc_collect_cycles();

        foreach (glob($this->directory.'/*') ?: [] as $file) {
            unlink($file);
        }

        rmdir($this->directory);

        parent::tearDown();
    }

    public function test_the_catalog_migrations_apply_roll_back_and_reapply(): void
    {
        $this->assertSame(0, Artisan::call('migrate', ['--database' => self::CONNECTION, '--force' => true]));
        $this->assertTables(present: true);
        $this->assertSame(1, $this->schema()->getConnection()->table('catalog_locks')->count());

        // The five catalog migrations and every later one (they come after the catalog).
        $steps = count(array_filter(glob(database_path('migrations/*.php')), fn (string $file) => basename($file) >= '2026_11_28_200000'));
        $this->assertSame(0, Artisan::call('migrate:rollback', ['--database' => self::CONNECTION, '--step' => $steps, '--force' => true]));
        $this->assertTables(present: false);
        $this->assertTrue($this->schema()->hasTable('users'), 'Rolling back the catalog must leave earlier tables.');

        $this->assertSame(0, Artisan::call('migrate', ['--database' => self::CONNECTION, '--force' => true]));
        $this->assertTables(present: true);
        $this->assertSame(['services'], $this->schema()->getConnection()->table('catalog_locks')->pluck('name')->all());
    }

    public function test_the_suite_database_is_not_the_migrated_file(): void
    {
        $this->assertNotSame(self::CONNECTION, DB::getDefaultConnection());
        $database = (string) config('database.connections.'.DB::getDefaultConnection().'.database');

        // In memory on SQLite; on an isolated MariaDB run, a temporary anes_tmp_* database.
        DB::connection()->getDriverName() === 'sqlite'
            ? $this->assertSame(':memory:', $database)
            : $this->assertMatchesRegularExpression('/^anes_tmp_[a-z0-9_]+$/', $database);
    }

    private function assertTables(bool $present): void
    {
        foreach (self::TABLES as $table) {
            $this->assertSame($present, $this->schema()->hasTable($table), $table);
        }
    }

    private function schema(): Builder
    {
        return Schema::connection(self::CONNECTION);
    }
}
