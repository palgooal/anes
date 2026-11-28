<?php

namespace Tests\Feature\Catalog;

use App\AuditAction;
use App\AuditSubject;
use App\Models\AuditLog;
use App\Models\Service;
use App\Services\Catalog\CatalogOperationRefused;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use LogicException;
use PDOException;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Support\CatalogTesting;
use Tests\TestCase;

/**
 * ServiceManager::create and ::update called directly (B2): field limits
 * (SVC-DEC-02), delivery methods (DEC-007), names unique after normalisation,
 * audit entries, no-op edits, and full rollback when a write or the audit fails.
 */
class ServiceManagerWriteTest extends TestCase
{
    use CatalogTesting, LazilyRefreshDatabase;

    public function test_a_new_service_is_inactive_placed_last_and_audited(): void
    {
        $admin = $this->admin();
        $first = $this->createService($admin, ['name' => 'الأولى (تجريبي)']);

        $service = $this->manager()->create($admin, $this->serviceData([
            'name' => "  الخدمة الثانية (تجريبي) \u{00A0}",
            'description' => '  وصف الخدمة الثانية للاختبار.  ',
        ]));

        $this->assertFalse($service->fresh()->is_active);
        $this->assertSame(1, $first->fresh()->sort_order);
        $this->assertSame(2, $service->fresh()->sort_order);
        $this->assertSame('الخدمة الثانية (تجريبي)', $service->fresh()->name);
        $this->assertSame('وصف الخدمة الثانية للاختبار.', $service->fresh()->description);

        $entry = $this->lastAudit();
        $this->assertSame(AuditAction::ServiceCreated, $entry->action);
        $this->assertSame(AuditSubject::Service, $entry->subject_type);
        $this->assertSame($service->id, $entry->subject_id);
        $this->assertTrue($entry->actor->is($admin));
        $this->assertNull($entry->reason);
        $this->assertSame([
            'name' => ['old' => null, 'new' => 'الخدمة الثانية (تجريبي)'],
            'description' => ['old' => null, 'new' => 'وصف الخدمة الثانية للاختبار.'],
            'duration_minutes' => ['old' => null, 'new' => 45],
            'supports_remote' => ['old' => null, 'new' => true],
            'supports_in_person' => ['old' => null, 'new' => false],
            'is_active' => ['old' => null, 'new' => false],
            'sort_order' => ['old' => null, 'new' => 2],
        ], $entry->changes);
    }

    public function test_the_first_service_in_an_empty_table_gets_position_one(): void
    {
        $this->assertSame(0, Service::query()->count());

        $this->assertSame(1, $this->createService()->fresh()->sort_order);
    }

    /**
     * @return array<string, array{0: array<string, mixed>, 1: string}>
     */
    public static function invalidData(): array
    {
        return [
            'name missing' => [['name' => null], 'name'],
            'name not a string' => [['name' => ['x']], 'name'],
            'name of 2 characters' => [['name' => 'اب'], 'name'],
            'name of 2 characters after trimming' => [['name' => "  اب \u{00A0}"], 'name'],
            'name of 151 characters' => [['name' => str_repeat('خ', 151)], 'name'],
            'description missing' => [['description' => ''], 'description'],
            'description of 9 characters' => [['description' => str_repeat('و', 9)], 'description'],
            'description of 1001 characters' => [['description' => str_repeat('و', 1001)], 'description'],
            'duration missing' => [['duration_minutes' => null], 'duration_minutes'],
            'duration of 10' => [['duration_minutes' => 10], 'duration_minutes'],
            'duration of 245' => [['duration_minutes' => 245], 'duration_minutes'],
            'duration not a multiple of 5' => [['duration_minutes' => 32], 'duration_minutes'],
            'duration not an integer' => [['duration_minutes' => 45.5], 'duration_minutes'],
            'duration as text' => [['duration_minutes' => 'خمسة'], 'duration_minutes'],
            'remote missing' => [['supports_remote' => null], 'supports_remote'],
            'in-person not a boolean' => [['supports_in_person' => 'نعم'], 'supports_in_person'],
            'no delivery method' => [['supports_remote' => false, 'supports_in_person' => false], 'supports_remote'],
            'in person while disabled' => [['supports_in_person' => true], 'supports_in_person'],
            'in person only while disabled' => [['supports_remote' => false, 'supports_in_person' => true], 'supports_in_person'],
        ];
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    #[DataProvider('invalidData')]
    public function test_invalid_data_is_refused_and_nothing_is_written(array $overrides, string $field): void
    {
        $admin = $this->admin();
        $existing = $this->createService($admin, ['name' => 'خدمة قائمة (تجريبي)']);
        $before = $this->catalogSnapshot();

        $this->assertRefused(fn () => $this->manager()->create($admin, $this->serviceData($overrides)), $field);
        $this->assertRefused(fn () => $this->manager()->update($admin, $existing, $this->serviceData($overrides)), $field);

        $this->assertSame($before, $this->catalogSnapshot());
    }

    /**
     * @return array<string, array{0: array<string, mixed>}>
     */
    public static function boundaryData(): array
    {
        return [
            'name of 3 characters' => [['name' => 'ابت']],
            'name of 150 Arabic characters' => [['name' => str_repeat('خ', 150)]],
            'name of 150 characters with surrounding spaces' => [['name' => '  '.str_repeat('خ', 150).'  ']],
            'description of 10 characters' => [['description' => str_repeat('و', 10)]],
            'description of 1000 characters' => [['description' => str_repeat('و', 1000)]],
            'duration of 15' => [['duration_minutes' => 15]],
            'duration of 240' => [['duration_minutes' => 240]],
            'duration as a numeric string' => [['duration_minutes' => '60']],
            'booleans as form values' => [['supports_remote' => '1', 'supports_in_person' => '0']],
        ];
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    #[DataProvider('boundaryData')]
    public function test_values_at_the_limits_are_accepted(array $overrides): void
    {
        $service = $this->createService(overrides: $overrides);

        $this->assertModelExists($service);
    }

    public function test_in_person_is_accepted_once_the_server_allows_it(): void
    {
        config(['services_catalog.in_person_enabled' => true]);

        $service = $this->createService(overrides: ['supports_remote' => false, 'supports_in_person' => true]);

        $this->assertTrue($service->fresh()->supports_in_person);
        $this->assertFalse($service->fresh()->supports_remote);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function sameNames(): array
    {
        return [
            'identical' => ['Spiritual Support'],
            'other letter case' => ['SPIRITUAL support'],
            'extra spaces' => ["  Spiritual \t Support  "],
            'no-break space' => ["Spiritual\u{00A0}Support"],
        ];
    }

    #[DataProvider('sameNames')]
    public function test_a_name_equal_after_normalisation_is_refused(string $name): void
    {
        $admin = $this->admin();
        $this->createService($admin, ['name' => 'Spiritual Support']);
        $other = $this->createService($admin, ['name' => 'خدمة أخرى (تجريبي)']);
        $before = $this->catalogSnapshot();

        $refused = $this->assertRefused(fn () => $this->createService($admin, ['name' => $name]), 'name');
        $this->assertSame('يوجد خدمة بهذا الاسم.', $refused->errors['name']);
        $this->assertRefused(fn () => $this->manager()->update($admin, $other, $this->serviceData(['name' => $name])), 'name');

        $this->assertSame($before, $this->catalogSnapshot());
    }

    public function test_a_service_can_change_the_case_of_its_own_name(): void
    {
        $admin = $this->admin();
        $service = $this->createService($admin, ['name' => 'spiritual support']);

        $this->manager()->update($admin, $service, $this->serviceData(['name' => 'Spiritual Support']));

        $this->assertSame('Spiritual Support', $service->fresh()->name);
        $this->assertSame(['name' => ['old' => 'spiritual support', 'new' => 'Spiritual Support']], $this->lastAudit()->changes);
    }

    public function test_an_edit_records_only_the_changed_fields_with_the_stored_old_values(): void
    {
        $admin = $this->admin();
        $service = $this->createService($admin);

        $this->manager()->update($admin, $service, $this->serviceData(['duration_minutes' => 60]));
        $first = $this->lastAudit();
        $this->manager()->update($admin, $service, $this->serviceData(['duration_minutes' => 90, 'description' => 'وصف جديد للخدمة بعد التعديل.']));
        $second = $this->lastAudit();

        $this->assertSame(AuditAction::ServiceUpdated, $first->action);
        $this->assertSame(['duration_minutes' => ['old' => 45, 'new' => 60]], $first->changes);
        $this->assertSame([
            'description' => ['old' => 'جلسة فردية عن بعد مع مرشد ديني وروحي.', 'new' => 'وصف جديد للخدمة بعد التعديل.'],
            'duration_minutes' => ['old' => 60, 'new' => 90],
        ], $second->changes);
    }

    public function test_old_values_come_from_the_database_not_from_a_stale_instance(): void
    {
        $admin = $this->admin();
        $service = $this->createService($admin);
        $stale = Service::query()->findOrFail($service->id);

        $this->manager()->update($admin, $service, $this->serviceData(['duration_minutes' => 60]));
        $this->manager()->update($admin, $stale, $this->serviceData(['duration_minutes' => 90]));

        $this->assertSame(['duration_minutes' => ['old' => 60, 'new' => 90]], $this->lastAudit()->changes);
    }

    public function test_an_edit_that_changes_nothing_writes_and_records_nothing(): void
    {
        $admin = $this->admin();
        $service = $this->createService($admin);
        DB::table('services')->update(['updated_at' => '2026-01-01 00:00:00']);
        $before = $this->catalogSnapshot();

        $result = $this->manager()->update($admin, $service, $this->serviceData([
            'name' => '  خدمة الدعم الروحي (تجريبي)  ',
            'duration_minutes' => '45',
            'supports_remote' => '1',
            'supports_in_person' => 0,
        ]));

        $this->assertFalse($result->wasChanged());
        $this->assertSame($before, $this->catalogSnapshot());
    }

    public function test_an_edit_never_touches_the_status_order_or_key(): void
    {
        $admin = $this->admin();
        $service = $this->createService($admin);

        $this->manager()->update($admin, $service, $this->serviceData([
            'duration_minutes' => 60,
            'is_active' => true,
            'sort_order' => 9,
            'name_key' => str_repeat('0', 64),
        ]));

        $fresh = $service->fresh();
        $this->assertFalse($fresh->is_active);
        $this->assertSame(1, $fresh->sort_order);
        $this->assertSame(Service::nameKey('خدمة الدعم الروحي (تجريبي)'), $fresh->name_key);
        $this->assertSame(['duration_minutes'], array_keys($this->lastAudit()->changes));
    }

    public function test_losing_a_race_for_a_name_gives_the_duplicate_message_and_keeps_nothing(): void
    {
        $admin = $this->admin();
        $before = $this->catalogSnapshot();

        // Another request commits the same name between the check and the insert.
        Event::listen('eloquent.creating: '.Service::class, function () {
            DB::table('services')->insert([
                'name' => 'منافس',
                'name_key' => Service::nameKey('Spiritual Support'),
                'description' => 'صف منافس للاختبار فقط.',
                'duration_minutes' => 30,
                'sort_order' => 99,
            ]);
        });

        $refused = $this->assertRefused(fn () => $this->createService($admin, ['name' => 'Spiritual Support']), 'name');

        $this->assertSame('يوجد خدمة بهذا الاسم.', $refused->errors['name']);
        $this->assertSame($before, $this->catalogSnapshot());
    }

    public function test_other_unique_violations_are_not_disguised_as_duplicate_names(): void
    {
        Event::listen('eloquent.creating: '.Service::class, function () {
            throw new UniqueConstraintViolationException('sqlite', 'insert into "x"', [], new PDOException('UNIQUE constraint failed: services.id'));
        });

        $this->expectException(UniqueConstraintViolationException::class);

        $this->createService();
    }

    public function test_a_save_cancelled_without_an_exception_rolls_everything_back(): void
    {
        $admin = $this->admin();
        $service = $this->createService($admin);
        $before = $this->catalogSnapshot();

        Event::listen('eloquent.saving: '.Service::class, fn () => false);

        foreach ([
            fn () => $this->createService($admin, ['name' => 'خدمة لن تحفظ (تجريبي)']),
            fn () => $this->manager()->update($admin, $service, $this->serviceData(['duration_minutes' => 60])),
        ] as $operation) {
            try {
                $operation();
                $this->fail('The cancelled save was treated as a success.');
            } catch (LogicException) {
                $this->assertSame($before, $this->catalogSnapshot());
            }
        }
    }

    public function test_a_failing_audit_entry_rolls_the_whole_operation_back(): void
    {
        $admin = $this->admin();
        $service = $this->createService($admin);
        $before = $this->catalogSnapshot();

        Event::listen('eloquent.creating: '.AuditLog::class, fn () => throw new RuntimeException('audit store unavailable'));

        foreach ([
            fn () => $this->createService($admin, ['name' => 'خدمة بلا تدقيق (تجريبي)']),
            fn () => $this->manager()->update($admin, $service, $this->serviceData(['duration_minutes' => 60])),
        ] as $operation) {
            try {
                $operation();
                $this->fail('The operation succeeded without its audit entry.');
            } catch (RuntimeException $exception) {
                $this->assertSame('audit store unavailable', $exception->getMessage());
                $this->assertSame($before, $this->catalogSnapshot());
            }
        }
    }

    public function test_an_audit_entry_cancelled_without_an_exception_rolls_the_operation_back(): void
    {
        $before = $this->catalogSnapshot();
        $admin = $this->admin();

        Event::listen('eloquent.creating: '.AuditLog::class, fn () => false);

        try {
            $this->createService($admin);
            $this->fail('The operation succeeded without its audit entry.');
        } catch (LogicException) {
            $this->assertSame($before, $this->catalogSnapshot());
        }
    }

    public function test_refusals_carry_only_arabic_messages_and_no_database_details(): void
    {
        $this->createService(overrides: ['name' => 'Spiritual Support']);

        $refused = $this->assertRefused(fn () => $this->createService(overrides: ['name' => 'spiritual support']));

        $this->assertInstanceOf(CatalogOperationRefused::class, $refused);
        $this->assertNull($refused->getPrevious());
        $this->assertStringNotContainsString('SQL', $refused->getMessage());
        $this->assertStringNotContainsString('name_key', implode(' ', $refused->errors));
    }
}
