<?php

namespace Tests\Feature\Catalog;

use App\AuditAction;
use App\AuditSubject;
use App\Models\AuditLog;
use App\Models\Service;
use App\Models\ServiceEligibility;
use App\Models\ServiceProvider;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * B1 schema of the service catalog (docs/03-design/ANIS-SERVICES-002.md 1):
 * columns, defaults, unique constraints, foreign keys and delete policies.
 */
class CatalogSchemaTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_the_catalog_tables_have_the_designed_columns(): void
    {
        $this->assertSame(
            ['id', 'name', 'name_key', 'description', 'duration_minutes', 'supports_remote', 'supports_in_person', 'is_active', 'sort_order', 'created_at', 'updated_at'],
            Schema::getColumnListing('services'),
        );
        $this->assertSame(['id', 'user_id', 'specialization', 'created_at', 'updated_at'], Schema::getColumnListing('service_providers'));
        $this->assertSame(['id', 'service_id', 'service_provider_id', 'created_at'], Schema::getColumnListing('service_eligibilities'));
        $this->assertSame(
            ['id', 'actor_id', 'action', 'subject_type', 'subject_id', 'changes', 'reason', 'created_at'],
            Schema::getColumnListing('audit_logs'),
        );
        $this->assertSame(['name'], Schema::getColumnListing('catalog_locks'));
    }

    public function test_the_audit_log_keeps_no_ip_address_or_user_agent(): void
    {
        $this->assertFalse(Schema::hasColumn('audit_logs', 'ip_address'));
        $this->assertFalse(Schema::hasColumn('audit_logs', 'user_agent'));
        $this->assertFalse(Schema::hasColumn('audit_logs', 'updated_at'));
    }

    public function test_the_unique_and_lookup_indexes_exist(): void
    {
        $this->assertIndex('services', ['name_key'], unique: true);
        $this->assertIndex('services', ['is_active', 'sort_order'], unique: false);
        $this->assertIndex('service_providers', ['user_id'], unique: true);
        $this->assertIndex('service_eligibilities', ['service_id', 'service_provider_id'], unique: true);
        $this->assertIndex('service_eligibilities', ['service_provider_id'], unique: false);
        $this->assertIndex('audit_logs', ['subject_type', 'subject_id'], unique: false);
        $this->assertIndex('audit_logs', ['created_at'], unique: false);
    }

    public function test_sort_order_is_not_unique(): void
    {
        foreach (Schema::getIndexes('services') as $index) {
            $this->assertFalse($index['unique'] && $index['columns'] === ['sort_order']);
        }
    }

    public function test_foreign_keys_restrict_deletion(): void
    {
        $this->assertForeignKey('service_providers', 'user_id', 'users');
        $this->assertForeignKey('service_eligibilities', 'service_id', 'services');
        $this->assertForeignKey('service_eligibilities', 'service_provider_id', 'service_providers');
        $this->assertForeignKey('audit_logs', 'actor_id', 'users');
    }

    public function test_an_account_with_a_provider_profile_cannot_be_deleted(): void
    {
        $profile = ServiceProvider::factory()->create();

        $this->expectException(QueryException::class);

        $profile->user->delete();
    }

    public function test_an_account_cannot_have_two_provider_profiles(): void
    {
        $user = User::factory()->create();
        $this->profileFor($user);

        $this->expectException(UniqueConstraintViolationException::class);

        $this->profileFor($user);
    }

    public function test_an_eligibility_link_cannot_be_duplicated(): void
    {
        $service = Service::factory()->create();
        $profile = ServiceProvider::factory()->create();
        $this->link($service, $profile);

        $this->expectException(UniqueConstraintViolationException::class);

        $this->link($service, $profile);
    }

    public function test_a_linked_service_or_profile_cannot_be_deleted(): void
    {
        $service = Service::factory()->create();
        $profile = ServiceProvider::factory()->create();
        $this->link($service, $profile);

        foreach ([fn () => $service->delete(), fn () => $profile->delete()] as $delete) {
            try {
                DB::transaction($delete);
                $this->fail('A linked row was deleted.');
            } catch (QueryException) {
                $this->assertTrue(true);
            }
        }

        $this->assertModelExists($service);
        $this->assertModelExists($profile);
    }

    public function test_removing_a_link_leaves_the_service_and_profile(): void
    {
        $service = Service::factory()->create();
        $profile = ServiceProvider::factory()->create();
        $link = $this->link($service, $profile);

        $link->delete();

        $this->assertModelMissing($link);
        $this->assertModelExists($service);
        $this->assertModelExists($profile);
    }

    public function test_an_audit_actor_cannot_be_deleted(): void
    {
        $admin = User::factory()->admin()->create();
        AuditLog::create([
            'actor_id' => $admin->id,
            'action' => AuditAction::ServiceCreated,
            'subject_type' => AuditSubject::Service,
            'subject_id' => 1,
            'created_at' => now(),
        ]);

        $this->expectException(QueryException::class);

        $admin->delete();
    }

    public function test_two_services_cannot_share_a_name_key(): void
    {
        Service::factory()->create(['name' => 'Spiritual Support']);

        $this->expectException(UniqueConstraintViolationException::class);

        Service::factory()->create(['name' => '  spiritual   SUPPORT ']);
    }

    public function test_the_migration_creates_one_lock_row_and_no_service_data(): void
    {
        $this->assertSame(['services'], DB::table('catalog_locks')->pluck('name')->all());
        $this->assertSame(0, DB::table('services')->count());
        $this->assertSame(0, DB::table('service_providers')->count());
        $this->assertSame(0, DB::table('service_eligibilities')->count());
        $this->assertSame(0, DB::table('audit_logs')->count());
    }

    public function test_the_lock_row_can_be_selected_for_update_inside_a_transaction(): void
    {
        $row = DB::transaction(fn () => DB::table('catalog_locks')->where('name', 'services')->lockForUpdate()->first());

        $this->assertSame('services', $row->name);
    }

    private function profileFor(User $user): ServiceProvider
    {
        $profile = new ServiceProvider(['specialization' => 'إرشاد ديني وروحي']);
        $profile->user()->associate($user);
        $profile->save();

        return $profile;
    }

    private function link(Service $service, ServiceProvider $profile): ServiceEligibility
    {
        $link = new ServiceEligibility;
        $link->service()->associate($service);
        $link->serviceProvider()->associate($profile);
        $link->save();

        return $link;
    }

    /**
     * @param  list<string>  $columns
     */
    private function assertIndex(string $table, array $columns, bool $unique): void
    {
        foreach (Schema::getIndexes($table) as $index) {
            if ($index['columns'] === $columns && $index['unique'] === $unique) {
                $this->assertTrue(true);

                return;
            }
        }

        $this->fail(sprintf('%s has no %s index on (%s).', $table, $unique ? 'unique' : 'plain', implode(', ', $columns)));
    }

    private function assertForeignKey(string $table, string $column, string $foreignTable): void
    {
        foreach (Schema::getForeignKeys($table) as $key) {
            if ($key['columns'] === [$column]) {
                $this->assertSame($foreignTable, $key['foreign_table']);
                $this->assertSame(['id'], $key['foreign_columns']);
                $this->assertSame('restrict', strtolower((string) $key['on_delete']));

                return;
            }
        }

        $this->fail("{$table}.{$column} has no foreign key.");
    }
}
