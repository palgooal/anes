<?php

namespace Tests\Feature\Catalog;

use App\Models\Service;
use App\Models\ServiceProvider;
use App\Services\Catalog\ActiveServices;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\CatalogTesting;
use Tests\TestCase;

/**
 * The channel-independent source of active services (SVC-DEC-01, SVC-FR-90 and 91,
 * SVC-BR-70 and 71).
 */
class ActiveServicesTest extends TestCase
{
    use CatalogTesting, LazilyRefreshDatabase;

    public function test_an_empty_catalog_gives_an_empty_list(): void
    {
        $this->assertSame([], $this->source()->all());
    }

    public function test_no_active_service_gives_an_empty_list(): void
    {
        $this->createService();

        $this->assertSame([], $this->source()->all());
    }

    public function test_only_active_services_in_display_order_with_three_fields(): void
    {
        $admin = $this->admin();
        $a = $this->createService($admin, ['name' => 'أ (تجريبي)', 'description' => 'وصف الخدمة أ للاختبار.']);
        $b = $this->createService($admin, ['name' => 'ب (تجريبي)']);
        $c = $this->createService($admin, ['name' => 'ج (تجريبي)', 'description' => 'وصف الخدمة ج للاختبار.']);
        $this->manager()->activate($admin, $a);
        $this->manager()->activate($admin, $c);
        $this->manager()->move($admin, $c, 'up');
        $this->manager()->move($admin, $c, 'up');
        $c->providers()->attach(ServiceProvider::factory()->create());

        $this->assertSame([
            ['id' => $c->id, 'name' => 'ج (تجريبي)', 'description' => 'وصف الخدمة ج للاختبار.'],
            ['id' => $a->id, 'name' => 'أ (تجريبي)', 'description' => 'وصف الخدمة أ للاختبار.'],
        ], $this->source()->all());
    }

    public function test_ties_in_position_are_ordered_by_creation_then_id(): void
    {
        $admin = $this->admin();
        $first = $this->createService($admin, ['name' => 'الأولى (تجريبي)']);
        $second = $this->createService($admin, ['name' => 'الثانية (تجريبي)']);
        $this->manager()->activate($admin, $first);
        $this->manager()->activate($admin, $second);
        DB::table('services')->update(['sort_order' => 1, 'created_at' => '2026-11-28 10:00:00']);

        $this->assertSame([$first->id, $second->id], array_column($this->source()->all(), 'id'));
    }

    public function test_a_deactivated_service_leaves_the_list(): void
    {
        $admin = $this->admin();
        $service = $this->createService($admin);
        $this->manager()->activate($admin, $service);
        $this->assertCount(1, $this->source()->all());

        $this->manager()->deactivate($admin, $service, 'سبب صالح لإيقاف الخدمة.');

        $this->assertSame([], $this->source()->all());
    }

    public function test_the_source_does_not_load_providers_or_other_columns(): void
    {
        $admin = $this->admin();
        $service = $this->createService($admin);
        $this->manager()->activate($admin, $service);

        DB::enableQueryLog();
        $this->source()->all();
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertCount(1, $queries);
        $this->assertStringNotContainsString('service_eligibilities', $queries[0]['query']);
        $this->assertStringNotContainsString('service_providers', $queries[0]['query']);
        $this->assertSame(['id', 'name', 'description'], array_keys($this->source()->all()[0]));
        $this->assertInstanceOf(Service::class, Service::query()->active()->first());
    }

    private function source(): ActiveServices
    {
        return $this->app->make(ActiveServices::class);
    }
}
