<?php

namespace Tests\Feature\Catalog;

use App\AuditAction;
use App\Models\AuditLog;
use App\Models\Service;
use App\Models\ServiceProvider;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Support\CatalogTesting;
use Tests\TestCase;

/**
 * ServiceManager::activate and ::deactivate (SVC-FR-30 and 31, SVC-BR-10 to 16).
 */
class ServiceManagerStatusTest extends TestCase
{
    use CatalogTesting, LazilyRefreshDatabase;

    public function test_a_service_without_providers_can_be_activated(): void
    {
        $admin = $this->admin();
        $service = $this->createService($admin);

        $this->manager()->activate($admin, $service);

        $this->assertTrue($service->fresh()->is_active);
        $this->assertSame(0, $service->providers()->count());
        $entry = $this->lastAudit();
        $this->assertSame(AuditAction::ServiceActivated, $entry->action);
        $this->assertSame(['is_active' => ['old' => false, 'new' => true]], $entry->changes);
        $this->assertNull($entry->reason);
    }

    public function test_a_service_stored_with_in_person_cannot_be_activated_while_it_is_disabled(): void
    {
        $admin = $this->admin();
        $service = $this->createService($admin);
        DB::table('services')->where('id', $service->id)->update(['supports_in_person' => true]);
        $before = $this->catalogSnapshot();

        $this->assertRefused(fn () => $this->manager()->activate($admin, $service), 'supports_in_person');

        $this->assertSame($before, $this->catalogSnapshot());
    }

    public function test_deactivating_needs_a_reason_and_keeps_data_and_links(): void
    {
        $admin = $this->admin();
        $service = $this->createService($admin);
        $this->manager()->activate($admin, $service);
        $service->providers()->attach(ServiceProvider::factory()->create());

        $this->manager()->deactivate($admin, $service, "  إيقاف مؤقت لمراجعة تشغيلية عامة.  \u{00A0}");

        $fresh = $service->fresh();
        $this->assertFalse($fresh->is_active);
        $this->assertSame('خدمة الدعم الروحي (تجريبي)', $fresh->name);
        $this->assertSame(1, $fresh->providers()->count());
        $entry = $this->lastAudit();
        $this->assertSame(AuditAction::ServiceDeactivated, $entry->action);
        $this->assertSame(['is_active' => ['old' => true, 'new' => false]], $entry->changes);
        $this->assertSame('إيقاف مؤقت لمراجعة تشغيلية عامة.', $entry->reason);
    }

    /**
     * @return array<string, array{0: mixed}>
     */
    public static function invalidReasons(): array
    {
        return [
            'missing' => [null],
            'empty' => [''],
            'spaces only' => ["   \u{00A0} "],
            'not a string' => [['سبب']],
            '9 characters' => [str_repeat('س', 9)],
            '9 characters after trimming' => ['  '.str_repeat('س', 9).'  '],
            '501 characters' => [str_repeat('س', 501)],
        ];
    }

    #[DataProvider('invalidReasons')]
    public function test_an_invalid_reason_is_refused_and_nothing_changes(mixed $reason): void
    {
        $admin = $this->admin();
        $service = $this->createService($admin);
        $this->manager()->activate($admin, $service);
        $before = $this->catalogSnapshot();

        $this->assertRefused(fn () => $this->manager()->deactivate($admin, $service, $reason), 'reason');

        $this->assertSame($before, $this->catalogSnapshot());
    }

    public function test_reasons_of_10_and_500_characters_are_accepted(): void
    {
        $admin = $this->admin();
        $service = $this->createService($admin);

        foreach ([str_repeat('س', 10), str_repeat('س', 500)] as $reason) {
            $this->manager()->activate($admin, $service);
            $this->manager()->deactivate($admin, $service, $reason);

            $this->assertSame($reason, $this->lastAudit()->reason);
        }
    }

    public function test_repeating_the_current_status_is_refused_without_an_audit_entry(): void
    {
        $admin = $this->admin();
        $service = $this->createService($admin);
        $before = $this->catalogSnapshot();

        $this->assertSame('الخدمة موقوفة مسبقًا.', $this->assertRefused(
            fn () => $this->manager()->deactivate($admin, $service, 'سبب صالح لإيقاف الخدمة.'),
        )->errors['catalog']);
        $this->assertSame($before, $this->catalogSnapshot());

        $this->manager()->activate($admin, $service);
        $before = $this->catalogSnapshot();

        $this->assertSame('الخدمة مفعّلة مسبقًا.', $this->assertRefused(
            fn () => $this->manager()->activate($admin, $service),
        )->errors['catalog']);
        $this->assertSame($before, $this->catalogSnapshot());
    }

    public function test_the_status_is_read_from_the_database_not_from_the_instance(): void
    {
        $admin = $this->admin();
        $service = $this->createService($admin);
        $stale = Service::query()->findOrFail($service->id);
        $this->manager()->activate($admin, $service);

        $this->assertRefused(fn () => $this->manager()->activate($admin, $stale));
        $this->manager()->deactivate($admin, $stale, 'سبب صالح لإيقاف الخدمة.');

        $this->assertFalse($service->fresh()->is_active);
    }

    public function test_a_failing_audit_entry_leaves_the_status_unchanged(): void
    {
        $admin = $this->admin();
        $service = $this->createService($admin);
        $before = $this->catalogSnapshot();

        Event::listen('eloquent.creating: '.AuditLog::class, fn () => throw new RuntimeException('audit store unavailable'));

        try {
            $this->manager()->activate($admin, $service);
            $this->fail('Activated without an audit entry.');
        } catch (RuntimeException) {
            $this->assertSame($before, $this->catalogSnapshot());
        }
    }

    public function test_there_is_no_delete_operation(): void
    {
        $this->assertFalse(method_exists($this->manager(), 'delete'));
        $this->assertFalse(method_exists($this->manager(), 'destroy'));
    }
}
