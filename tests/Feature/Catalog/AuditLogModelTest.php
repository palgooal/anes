<?php

namespace Tests\Feature\Catalog;

use App\AuditAction;
use App\AuditSubject;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Carbon;
use LogicException;
use Tests\TestCase;

/**
 * The audit log model is append-only at model level (ANIS-DEV-DEC-006). This
 * protection relies on Eloquent events: the query builder and raw SQL bypass it,
 * as documented in docs/03-design/ANIS-SERVICES-002.md 1.4.
 */
class AuditLogModelTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_an_entry_is_stored_with_its_casts(): void
    {
        $entry = $this->entry()->fresh();

        $this->assertSame(AuditAction::ServiceDeactivated, $entry->action);
        $this->assertSame(AuditSubject::Service, $entry->subject_type);
        $this->assertSame(7, $entry->subject_id);
        $this->assertSame(['is_active' => ['old' => true, 'new' => false]], $entry->changes);
        $this->assertSame('إيقاف مؤقت لأسباب تشغيلية عامة.', $entry->reason);
        $this->assertInstanceOf(Carbon::class, $entry->created_at);
        $this->assertTrue($entry->actor->is(User::query()->sole()));
    }

    public function test_an_entry_cannot_be_changed_through_the_model(): void
    {
        $entry = $this->entry();

        $this->expectException(LogicException::class);

        $entry->update(['reason' => 'سبب معدّل بعد التسجيل.']);
    }

    public function test_an_entry_cannot_be_deleted_through_the_model(): void
    {
        $entry = $this->entry();

        try {
            $entry->delete();
            $this->fail('The entry was deleted.');
        } catch (LogicException) {
            $this->assertModelExists($entry);
        }
    }

    public function test_every_action_and_subject_value_fits_its_column(): void
    {
        foreach (AuditAction::cases() as $action) {
            $this->assertLessThanOrEqual(40, strlen($action->value));
        }

        foreach (AuditSubject::cases() as $subject) {
            $this->assertLessThanOrEqual(40, strlen($subject->value));
        }
    }

    private function entry(): AuditLog
    {
        return AuditLog::create([
            'actor_id' => User::factory()->admin()->create()->id,
            'action' => AuditAction::ServiceDeactivated,
            'subject_type' => AuditSubject::Service,
            'subject_id' => 7,
            'changes' => ['is_active' => ['old' => true, 'new' => false]],
            'reason' => 'إيقاف مؤقت لأسباب تشغيلية عامة.',
            'created_at' => now(),
        ]);
    }
}
