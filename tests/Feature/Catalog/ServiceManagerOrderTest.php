<?php

namespace Tests\Feature\Catalog;

use App\AuditAction;
use App\Models\AuditLog;
use App\Models\Service;
use App\Services\Catalog\CatalogLockUnavailable;
use App\Services\Catalog\CatalogOperationRefused;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use RuntimeException;
use Tests\Support\CatalogTesting;
use Tests\TestCase;

/**
 * Display order (SVC-FR-40, SVC-BR-20 to 22, SVC-BR-57) and the catalog lock row
 * (REV-TD-01). SQLite runs these one after another: they check the order rules,
 * not real concurrency on InnoDB (B6).
 */
class ServiceManagerOrderTest extends TestCase
{
    use CatalogTesting, LazilyRefreshDatabase;

    public function test_creating_services_gives_contiguous_positions(): void
    {
        $admin = $this->admin();

        $ids = array_map(fn (int $n) => $this->createService($admin, ['name' => "خدمة {$n} (تجريبي)"])->id, range(1, 5));

        $this->assertSame($ids, Service::query()->ordered()->pluck('id')->all());
        $this->assertSame([1, 2, 3, 4, 5], Service::query()->ordered()->pluck('sort_order')->all());
    }

    public function test_moving_swaps_with_the_neighbour_and_records_the_whole_order(): void
    {
        $admin = $this->admin();
        [$a, $b, $c] = $this->threeServices($admin);

        $moved = $this->manager()->move($admin, $c, 'up');

        $this->assertSame(2, $moved->sort_order);
        $this->assertSame([$a->id, $c->id, $b->id], Service::query()->ordered()->pluck('id')->all());
        $entry = $this->lastAudit();
        $this->assertSame(AuditAction::ServiceReordered, $entry->action);
        $this->assertSame($c->id, $entry->subject_id);
        $this->assertSame([
            'sort_order' => ['old' => 3, 'new' => 2],
            'order' => ['old' => [$a->id, $b->id, $c->id], 'new' => [$a->id, $c->id, $b->id]],
        ], $entry->changes);

        $this->manager()->move($admin, $a, 'down');
        $this->assertSame([$c->id, $a->id, $b->id], Service::query()->ordered()->pluck('id')->all());
    }

    public function test_moving_past_either_end_is_refused_without_an_entry(): void
    {
        $admin = $this->admin();
        [$a, , $c] = $this->threeServices($admin);
        $before = $this->catalogSnapshot();

        $this->assertSame('الخدمة في أعلى القائمة.', $this->assertRefused(fn () => $this->manager()->move($admin, $a, 'up'), 'direction')->errors['direction']);
        $this->assertSame('الخدمة في آخر القائمة.', $this->assertRefused(fn () => $this->manager()->move($admin, $c, 'down'), 'direction')->errors['direction']);
        $this->assertRefused(fn () => $this->manager()->move($admin, $a, 'sideways'), 'direction');

        $this->assertSame($before, $this->catalogSnapshot());
    }

    public function test_inactive_services_keep_their_place_in_the_single_order(): void
    {
        $admin = $this->admin();
        [$a, $b, $c] = $this->threeServices($admin);
        $this->manager()->activate($admin, $a);
        $this->manager()->activate($admin, $c);

        $this->manager()->move($admin, $c, 'up');

        $this->assertSame([$a->id, $c->id, $b->id], Service::query()->ordered()->pluck('id')->all());
        $this->assertSame([$a->id, $c->id], Service::query()->active()->pluck('id')->all());
    }

    public function test_a_long_sequence_of_creates_and_moves_keeps_a_contiguous_unique_order(): void
    {
        $admin = $this->admin();
        mt_srand(20261128);

        for ($n = 1; $n <= 8; $n++) {
            $this->createService($admin, ['name' => "خدمة رقم {$n} (تجريبي)"]);

            for ($m = 0; $m < 4; $m++) {
                $service = Service::query()->inRandomOrder()->first();

                try {
                    $this->manager()->move($admin, $service, mt_rand(0, 1) ? 'up' : 'down');
                } catch (CatalogOperationRefused) {
                    // At an end of the list: refused, order unchanged.
                }

                $positions = Service::query()->ordered()->pluck('sort_order')->all();
                $this->assertSame(range(1, Service::query()->count()), $positions);
            }
        }
    }

    public function test_moving_repairs_gaps_and_duplicate_positions(): void
    {
        $admin = $this->admin();
        [$a, $b, $c] = $this->threeServices($admin);
        DB::table('services')->where('id', $a->id)->update(['sort_order' => 3]);
        DB::table('services')->where('id', $b->id)->update(['sort_order' => 7]);
        DB::table('services')->where('id', $c->id)->update(['sort_order' => 7]);

        $this->manager()->move($admin, $c, 'up');

        $this->assertSame([$a->id, $c->id, $b->id], Service::query()->ordered()->pluck('id')->all());
        $this->assertSame([1, 2, 3], Service::query()->ordered()->pluck('sort_order')->all());
    }

    public function test_a_failing_audit_entry_leaves_the_order_unchanged(): void
    {
        $admin = $this->admin();
        [, , $c] = $this->threeServices($admin);
        $before = $this->catalogSnapshot();

        Event::listen('eloquent.creating: '.AuditLog::class, fn () => throw new RuntimeException('audit store unavailable'));

        try {
            $this->manager()->move($admin, $c, 'up');
            $this->fail('Reordered without an audit entry.');
        } catch (RuntimeException) {
            $this->assertSame($before, $this->catalogSnapshot());
        }
    }

    public function test_creating_and_moving_stop_when_the_lock_row_is_missing(): void
    {
        $admin = $this->admin();
        [, $b] = $this->threeServices($admin);
        DB::table('catalog_locks')->delete();
        $before = $this->catalogSnapshot();

        foreach ([
            fn () => $this->createService($admin, ['name' => 'خدمة دون قفل (تجريبي)']),
            fn () => $this->manager()->move($admin, $b, 'up'),
        ] as $operation) {
            try {
                $operation();
                $this->fail('The operation ran without the catalog lock.');
            } catch (CatalogLockUnavailable) {
                $this->assertSame($before, $this->catalogSnapshot());
            }
        }
    }

    public function test_editing_and_status_changes_do_not_need_the_lock_row(): void
    {
        $admin = $this->admin();
        $service = $this->createService($admin);
        DB::table('catalog_locks')->delete();

        $this->manager()->update($admin, $service, $this->serviceData(['duration_minutes' => 60]));
        $this->manager()->activate($admin, $service);

        $this->assertTrue($service->fresh()->is_active);
    }

    /**
     * @return list<Service>
     */
    private function threeServices($admin): array
    {
        return array_map(fn (string $name) => $this->createService($admin, ['name' => $name]), ['أ (تجريبي)', 'ب (تجريبي)', 'ج (تجريبي)']);
    }
}
