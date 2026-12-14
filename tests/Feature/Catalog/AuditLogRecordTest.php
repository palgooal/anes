<?php

namespace Tests\Feature\Catalog;

use App\AuditAction;
use App\AuditSubject;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * AuditLog::record (ANIS-DEV-DEC-006, SVC-BR-60 to 66): inside a transaction
 * only, allow-listed fields only, reasons exactly where required.
 */
class AuditLogRecordTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_an_entry_is_recorded_inside_a_transaction(): void
    {
        $admin = User::factory()->admin()->create();

        $entry = DB::transaction(fn () => AuditLog::record($admin, AuditAction::ServiceUpdated, AuditSubject::Service, 5, [
            'duration_minutes' => ['old' => 45, 'new' => 60],
        ]));

        $this->assertTrue($entry->exists);
        $stored = (array) DB::table('audit_logs')->where('id', $entry->id)->sole();
        $this->assertSame($admin->id, (int) $stored['actor_id']);
        $this->assertSame('service.updated', $stored['action']);
        $this->assertSame('service', $stored['subject_type']);
        $this->assertSame(5, (int) $stored['subject_id']);
        $this->assertSame(['duration_minutes' => ['old' => 45, 'new' => 60]], json_decode($stored['changes'], true));
        $this->assertNull($stored['reason']);
        $this->assertSame(['id', 'actor_id', 'action', 'subject_type', 'subject_id', 'changes', 'reason', 'created_at'], array_keys($stored));
    }

    public function test_recording_outside_a_transaction_is_refused(): void
    {
        $admin = User::factory()->admin()->create();
        // The suite wraps each test in a transaction: leave it to call record() bare.
        $level = DB::transactionLevel();

        try {
            while (DB::transactionLevel() > 0) {
                DB::rollBack();
            }

            $this->expectException(LogicException::class);
            AuditLog::record($admin, AuditAction::ServiceCreated, AuditSubject::Service, 1);
        } finally {
            while (DB::transactionLevel() < $level) {
                DB::beginTransaction();
            }
        }
    }

    /**
     * @return array<string, array{0: AuditSubject, 1: string}>
     */
    public static function fieldsOutsideTheList(): array
    {
        return [
            'service password' => [AuditSubject::Service, 'password'],
            'service name key' => [AuditSubject::Service, 'name_key'],
            'service IP address' => [AuditSubject::Service, 'ip_address'],
            'provider phone' => [AuditSubject::ServiceProvider, 'phone'],
            'provider qualifications' => [AuditSubject::ServiceProvider, 'qualifications'],
            'eligibility notes' => [AuditSubject::ServiceEligibility, 'notes'],
            'service field on a provider' => [AuditSubject::ServiceProvider, 'description'],
        ];
    }

    #[DataProvider('fieldsOutsideTheList')]
    public function test_fields_outside_the_allow_list_are_refused(AuditSubject $subject, string $field): void
    {
        $admin = User::factory()->admin()->create();

        try {
            DB::transaction(fn () => AuditLog::record($admin, AuditAction::ServiceUpdated, $subject, 1, [$field => ['old' => 'a', 'new' => 'b']]));
            $this->fail("{$field} was recorded.");
        } catch (LogicException) {
            $this->assertSame(0, AuditLog::query()->count());
        }
    }

    public function test_a_change_must_hold_exactly_old_and_new(): void
    {
        $admin = User::factory()->admin()->create();

        foreach ([['new' => 1], ['old' => 1, 'new' => 2, 'extra' => 3], 'plain value'] as $change) {
            try {
                DB::transaction(fn () => AuditLog::record($admin, AuditAction::ServiceUpdated, AuditSubject::Service, 1, ['name' => $change]));
                $this->fail('A malformed change was recorded.');
            } catch (LogicException) {
                $this->assertSame(0, AuditLog::query()->count());
            }
        }
    }

    public function test_a_reason_is_required_exactly_for_the_listed_actions(): void
    {
        $admin = User::factory()->admin()->create();

        foreach (AuditAction::cases() as $action) {
            // The launch hardening added the account and phone actions (PND-AUTH-09 to 11).
            $needsReason = in_array($action, [
                AuditAction::ServiceDeactivated, AuditAction::EligibilityRevoked, AuditAction::BookingCancelled, AuditAction::BookingException24h, AuditAction::SessionResultViewed,
                AuditAction::AccountStatusChanged, AuditAction::PhoneChangeRequested, AuditAction::PhoneChangeApproved, AuditAction::PhoneChangeCancelled, AuditAction::StaffPhoneChanged,
            ], true);

            foreach ([null, 'سبب تشغيلي عام للاختبار.'] as $reason) {
                $valid = $needsReason === ($reason !== null);

                try {
                    DB::transaction(fn () => AuditLog::record($admin, $action, AuditSubject::Service, 1, null, $reason));
                    $this->assertTrue($valid, "{$action->value} accepted an invalid reason.");
                } catch (LogicException) {
                    $this->assertFalse($valid, "{$action->value} refused a valid reason.");
                }
            }
        }
    }
}
