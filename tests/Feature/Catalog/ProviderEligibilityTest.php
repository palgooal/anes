<?php

namespace Tests\Feature\Catalog;

use App\AccountStatus;
use App\AuditAction;
use App\AuditSubject;
use App\Models\AuditLog;
use App\Models\Service;
use App\Models\ServiceEligibility;
use App\Models\ServiceProvider;
use App\Models\User;
use App\Services\Catalog\ActiveServices;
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
 * ProviderManager::grant and ::revoke (SVC-FR-60 to 63, SVC-BR-40 to 44, TD-02).
 */
class ProviderEligibilityTest extends TestCase
{
    use CatalogTesting, LazilyRefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = $this->admin();
    }

    public function test_a_link_can_be_granted_for_an_inactive_service_and_is_audited(): void
    {
        $service = $this->createService($this->admin);
        $profile = $this->profile();

        $link = $this->providers()->grant($this->admin, $service, $profile);

        $this->assertFalse($service->fresh()->is_active);
        $this->assertSame([$profile->id], $service->providers()->pluck('service_providers.id')->all());
        $entry = $this->lastAudit();
        $this->assertSame(AuditAction::EligibilityGranted, $entry->action);
        $this->assertSame(AuditSubject::ServiceEligibility, $entry->subject_type);
        $this->assertSame($link->id, $entry->subject_id);
        $this->assertNull($entry->reason);
        $this->assertSame([
            'service_id' => ['old' => null, 'new' => $service->id],
            'service_provider_id' => ['old' => null, 'new' => $profile->id],
        ], $entry->changes);
    }

    public function test_a_link_does_not_activate_the_service_or_make_it_listed(): void
    {
        $service = $this->createService($this->admin);

        $this->providers()->grant($this->admin, $service, $this->profile());

        $this->assertFalse($service->fresh()->is_active);
        $this->assertSame([], $this->app->make(ActiveServices::class)->all());
    }

    public function test_a_duplicate_link_is_refused(): void
    {
        $service = $this->createService($this->admin);
        $profile = $this->profile();
        $this->providers()->grant($this->admin, $service, $profile);
        $before = $this->fullSnapshot();

        $this->assertSame('مقدم الخدمة مرتبط بهذه الخدمة.', $this->assertRefused(
            fn () => $this->providers()->grant($this->admin, $service, $profile), 'service_provider_id',
        )->errors['service_provider_id']);
        $this->assertSame($before, $this->fullSnapshot());
    }

    public function test_losing_a_race_for_the_same_link_gives_the_duplicate_message(): void
    {
        $service = $this->createService($this->admin);
        $profile = $this->profile();
        $before = $this->fullSnapshot();

        Event::listen('eloquent.creating: '.ServiceEligibility::class, function () use ($service, $profile) {
            DB::table('service_eligibilities')->insert(['service_id' => $service->id, 'service_provider_id' => $profile->id]);
        });

        $this->assertSame('مقدم الخدمة مرتبط بهذه الخدمة.', $this->assertRefused(
            fn () => $this->providers()->grant($this->admin, $service, $profile), 'service_provider_id',
        )->errors['service_provider_id']);
        $this->assertSame($before, $this->fullSnapshot());
    }

    public function test_other_unique_violations_are_rethrown(): void
    {
        Event::listen('eloquent.creating: '.ServiceEligibility::class, function () {
            throw new UniqueConstraintViolationException('sqlite', 'insert into "x"', [], new PDOException('UNIQUE constraint failed: services.name_key'));
        });

        $this->expectException(UniqueConstraintViolationException::class);

        $this->providers()->grant($this->admin, $this->createService($this->admin), $this->profile());
    }

    /**
     * @return array<string, array{0: array<string, string>, 1: string}>
     */
    public static function accountChanges(): array
    {
        return [
            'suspended' => [['status' => 'suspended'], 'حساب مقدم الخدمة غير نشط.'],
            'pending' => [['status' => 'pending'], 'حساب مقدم الخدمة غير نشط.'],
            'role changed to medical' => [['role' => 'medical'], 'هذا الدور غير مؤهل لتقديم الخدمات حاليًا.'],
            'role changed to legal' => [['role' => 'legal'], 'هذا الدور غير مؤهل لتقديم الخدمات حاليًا.'],
            'role changed to admin' => [['role' => 'admin'], 'هذا الدور غير مؤهل لتقديم الخدمات حاليًا.'],
        ];
    }

    /**
     * @param  array<string, string>  $change
     */
    #[DataProvider('accountChanges')]
    public function test_granting_is_refused_once_the_account_no_longer_qualifies(array $change, string $message): void
    {
        $service = $this->createService($this->admin);
        $profile = $this->profile();
        // The loaded profile and its account still look valid; the stored account does not.
        $profile->load('user');
        DB::table('users')->where('id', $profile->user_id)->update($change);
        $before = $this->fullSnapshot();

        $this->assertSame($message, $this->assertRefused(
            fn () => $this->providers()->grant($this->admin, $service, $profile), 'service_provider_id',
        )->errors['service_provider_id']);
        $this->assertSame($before, $this->fullSnapshot());
    }

    public function test_suspending_the_account_keeps_its_links(): void
    {
        $service = $this->createService($this->admin);
        $profile = $this->profile();
        $this->providers()->grant($this->admin, $service, $profile);

        $profile->user->update(['status' => AccountStatus::Suspended]);

        $this->assertSame(1, ServiceEligibility::query()->count());
        $this->assertFalse($profile->fresh()->isAssignable());
    }

    public function test_revoking_removes_the_link_only_and_keeps_its_identity_in_the_audit(): void
    {
        $service = $this->createService($this->admin);
        $other = $this->createService($this->admin, ['name' => 'خدمة أخرى (تجريبي)']);
        $profile = $this->profile();
        $link = $this->providers()->grant($this->admin, $service, $profile);
        $this->providers()->grant($this->admin, $other, $profile);
        $account = $profile->user->fresh();

        $this->providers()->revoke($this->admin, $service, $profile, '  إعادة تنظيم مقدمي الخدمة تشغيليًا.  ');

        $this->assertModelMissing($link);
        $this->assertModelExists($service);
        $this->assertModelExists($profile);
        $this->assertSame([$other->id], $profile->services()->pluck('services.id')->all());
        $this->assertSame($account->status, $profile->user->fresh()->status);
        $this->assertSame($account->role, $profile->user->fresh()->role);

        $entry = $this->lastAudit();
        $this->assertSame(AuditAction::EligibilityRevoked, $entry->action);
        $this->assertSame(AuditSubject::ServiceEligibility, $entry->subject_type);
        $this->assertSame($link->id, $entry->subject_id);
        $this->assertSame('إعادة تنظيم مقدمي الخدمة تشغيليًا.', $entry->reason);
        $this->assertSame([
            'service_id' => ['old' => $service->id, 'new' => null],
            'service_provider_id' => ['old' => $profile->id, 'new' => null],
        ], $entry->changes);
    }

    public function test_a_link_can_be_revoked_after_the_provider_stopped_qualifying(): void
    {
        $service = $this->createService($this->admin);
        $profile = $this->profile();
        $this->providers()->grant($this->admin, $service, $profile);
        DB::table('users')->where('id', $profile->user_id)->update(['status' => 'suspended', 'role' => 'medical']);

        $this->providers()->revoke($this->admin, $service, $profile, 'الحساب موقوف ولم يعد مؤهلًا.');

        $this->assertSame(0, ServiceEligibility::query()->count());
    }

    public function test_revoking_a_missing_link_is_refused(): void
    {
        $service = $this->createService($this->admin);
        $profile = $this->profile();
        $before = $this->fullSnapshot();

        $this->assertSame('مقدم الخدمة غير مرتبط بهذه الخدمة.', $this->assertRefused(
            fn () => $this->providers()->revoke($this->admin, $service, $profile, 'سبب صالح لإزالة الرابط.'), 'service_provider_id',
        )->errors['service_provider_id']);
        $this->assertSame($before, $this->fullSnapshot());
    }

    /**
     * @return array<string, array{0: mixed}>
     */
    public static function invalidReasons(): array
    {
        return [
            'missing' => [null],
            'spaces only' => ["  \u{00A0} "],
            '9 characters' => [str_repeat('س', 9)],
            '501 characters' => [str_repeat('س', 501)],
        ];
    }

    #[DataProvider('invalidReasons')]
    public function test_revoking_needs_a_valid_reason(mixed $reason): void
    {
        $service = $this->createService($this->admin);
        $profile = $this->profile();
        $this->providers()->grant($this->admin, $service, $profile);
        $before = $this->fullSnapshot();

        $refused = $this->assertRefused(fn () => $this->providers()->revoke($this->admin, $service, $profile, $reason), 'reason');

        $this->assertContains($refused->errors['reason'], ['اكتب سبب الإزالة.', 'السبب بين 10 و500 حرف.']);
        $this->assertSame($before, $this->fullSnapshot());
    }

    public function test_reasons_of_10_and_500_characters_are_accepted(): void
    {
        $service = $this->createService($this->admin);
        $profile = $this->profile();

        foreach ([str_repeat('س', 10), str_repeat('س', 500)] as $reason) {
            $this->providers()->grant($this->admin, $service, $profile);
            $this->providers()->revoke($this->admin, $service, $profile, $reason);

            $this->assertSame($reason, $this->lastAudit()->reason);
        }
    }

    public function test_a_revoked_link_can_be_granted_again_as_a_new_link(): void
    {
        $service = $this->createService($this->admin);
        $profile = $this->profile();
        $first = $this->providers()->grant($this->admin, $service, $profile);
        $this->providers()->revoke($this->admin, $service, $profile, 'سبب صالح لإزالة الرابط.');

        $second = $this->providers()->grant($this->admin, $service, $profile);

        $this->assertNotSame($first->id, $second->id);
        $this->assertSame(
            [AuditAction::EligibilityGranted, AuditAction::EligibilityRevoked, AuditAction::EligibilityGranted],
            AuditLog::query()->where('subject_type', AuditSubject::ServiceEligibility)->orderBy('id')->pluck('action')->all(),
        );
    }

    public function test_a_deleted_service_or_profile_is_refused(): void
    {
        $service = $this->createService($this->admin);
        $profile = $this->profile();
        $ghostService = Service::factory()->make(['id' => 999999]);
        $ghostProfile = ServiceProvider::factory()->make(['id' => 999999]);

        $this->assertRefused(fn () => $this->providers()->grant($this->admin, $ghostService, $profile), 'catalog');
        $this->assertRefused(fn () => $this->providers()->grant($this->admin, $service, $ghostProfile), 'service_provider_id');
        $this->assertRefused(fn () => $this->providers()->revoke($this->admin, $service, $ghostProfile, 'سبب صالح لإزالة الرابط.'), 'service_provider_id');
        $this->assertSame(0, ServiceEligibility::query()->count());
    }

    public function test_a_cancelled_write_or_delete_rolls_back(): void
    {
        $service = $this->createService($this->admin);
        $other = $this->createService($this->admin, ['name' => 'خدمة أخرى (تجريبي)']);
        $profile = $this->profile();
        $this->providers()->grant($this->admin, $service, $profile);
        $before = $this->fullSnapshot();

        Event::listen('eloquent.saving: '.ServiceEligibility::class, fn () => false);
        Event::listen('eloquent.deleting: '.ServiceEligibility::class, fn () => false);

        foreach ([
            fn () => $this->providers()->grant($this->admin, $other, $profile),
            fn () => $this->providers()->revoke($this->admin, $service, $profile, 'سبب صالح لإزالة الرابط.'),
        ] as $operation) {
            try {
                $operation();
                $this->fail('A cancelled write was treated as a success.');
            } catch (LogicException) {
                $this->assertSame($before, $this->fullSnapshot());
            }
        }
    }

    public function test_a_failing_audit_entry_rolls_back_grant_and_revoke(): void
    {
        $service = $this->createService($this->admin);
        $other = $this->createService($this->admin, ['name' => 'خدمة أخرى (تجريبي)']);
        $profile = $this->profile();
        $this->providers()->grant($this->admin, $service, $profile);
        $before = $this->fullSnapshot();

        Event::listen('eloquent.creating: '.AuditLog::class, fn () => throw new RuntimeException('audit store unavailable'));

        foreach ([
            fn () => $this->providers()->grant($this->admin, $other, $profile),
            fn () => $this->providers()->revoke($this->admin, $service, $profile, 'سبب صالح لإزالة الرابط.'),
        ] as $operation) {
            try {
                $operation();
                $this->fail('The operation succeeded without its audit entry.');
            } catch (RuntimeException $exception) {
                $this->assertSame('audit store unavailable', $exception->getMessage());
                $this->assertSame($before, $this->fullSnapshot());
            }
        }
    }

    private function profile(): ServiceProvider
    {
        return $this->providers()->createProfile($this->admin, User::factory()->create(), 'إرشاد ديني وروحي');
    }
}
