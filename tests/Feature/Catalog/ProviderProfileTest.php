<?php

namespace Tests\Feature\Catalog;

use App\AccountStatus;
use App\AuditAction;
use App\AuditSubject;
use App\Models\AuditLog;
use App\Models\ServiceProvider;
use App\Models\User;
use App\UserRole;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use LogicException;
use PDOException;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Support\CatalogTesting;
use Tests\TestCase;

/**
 * ProviderManager::createProfile and ::updateSpecialization (SVC-FR-50 to 54,
 * SVC-BR-30 to 37, SVC-DEC-02 and 03), called directly.
 */
class ProviderProfileTest extends TestCase
{
    use CatalogTesting, LazilyRefreshDatabase;

    /**
     * @return array<string, array{0: UserRole}>
     */
    public static function allowedRoles(): array
    {
        return ['guide' => [UserRole::Guide], 'fiqh' => [UserRole::Fiqh]];
    }

    #[DataProvider('allowedRoles')]
    public function test_a_profile_is_created_for_an_active_account_of_an_allowed_role(UserRole $role): void
    {
        $admin = $this->admin();
        $account = User::factory()->role($role)->create();
        $users = User::query()->count();

        $profile = $this->providers()->createProfile($admin, $account, "  فقه المريض والمرافق \u{00A0}");

        $this->assertSame($account->id, $profile->fresh()->user_id);
        $this->assertSame('فقه المريض والمرافق', $profile->fresh()->specialization);
        $this->assertSame($users, User::query()->count(), 'No account may be created.');
        $this->assertSame(0, DB::table('service_eligibilities')->count(), 'No eligibility may be granted.');
        $this->assertSame(AccountStatus::Active, $account->fresh()->status);
        $this->assertFalse(Schema::hasColumn('service_providers', 'status'));

        $entry = $this->lastAudit();
        $this->assertSame(AuditAction::ProviderCreated, $entry->action);
        $this->assertSame(AuditSubject::ServiceProvider, $entry->subject_type);
        $this->assertSame($profile->id, $entry->subject_id);
        $this->assertTrue($entry->actor->is($admin));
        $this->assertSame([
            'user_id' => ['old' => null, 'new' => $account->id],
            'specialization' => ['old' => null, 'new' => 'فقه المريض والمرافق'],
        ], $entry->changes);
    }

    /**
     * @return array<string, array{0: UserRole, 1: AccountStatus, 2: string}>
     */
    public static function refusedAccounts(): array
    {
        return [
            'medical' => [UserRole::Medical, AccountStatus::Active, 'هذا الدور غير مؤهل لتقديم الخدمات حاليًا.'],
            'legal' => [UserRole::Legal, AccountStatus::Active, 'هذا الدور غير مؤهل لتقديم الخدمات حاليًا.'],
            'admin' => [UserRole::Admin, AccountStatus::Active, 'هذا الدور غير مؤهل لتقديم الخدمات حاليًا.'],
            'patient' => [UserRole::Patient, AccountStatus::Active, 'هذا الدور غير مؤهل لتقديم الخدمات حاليًا.'],
            'companion' => [UserRole::Companion, AccountStatus::Active, 'هذا الدور غير مؤهل لتقديم الخدمات حاليًا.'],
            'suspended guide' => [UserRole::Guide, AccountStatus::Suspended, 'لا يمكن إنشاء ملف لحساب غير نشط.'],
            'pending guide' => [UserRole::Guide, AccountStatus::Pending, 'لا يمكن إنشاء ملف لحساب غير نشط.'],
            'pending fiqh' => [UserRole::Fiqh, AccountStatus::Pending, 'لا يمكن إنشاء ملف لحساب غير نشط.'],
        ];
    }

    #[DataProvider('refusedAccounts')]
    public function test_other_roles_and_inactive_accounts_are_refused(UserRole $role, AccountStatus $status, string $message): void
    {
        $admin = $this->admin();
        $account = User::factory()->role($role)->create(['status' => $status]);
        $before = $this->fullSnapshot();

        $refused = $this->assertRefused(fn () => $this->providers()->createProfile($admin, $account, 'إرشاد ديني وروحي'), 'user_id');

        $this->assertSame($message, $refused->errors['user_id']);
        $this->assertSame($before, $this->fullSnapshot());
    }

    /**
     * @return array<string, array{0: array<string, string>, 1: string}>
     */
    public static function changesAfterLoading(): array
    {
        return [
            'suspended after loading' => [['status' => 'suspended'], 'لا يمكن إنشاء ملف لحساب غير نشط.'],
            'role changed after loading' => [['role' => 'medical'], 'هذا الدور غير مؤهل لتقديم الخدمات حاليًا.'],
        ];
    }

    /**
     * @param  array<string, string>  $change
     */
    #[DataProvider('changesAfterLoading')]
    public function test_the_account_is_checked_as_stored_not_as_loaded(array $change, string $message): void
    {
        $admin = $this->admin();
        $account = User::factory()->create();
        DB::table('users')->where('id', $account->id)->update($change);
        $before = $this->fullSnapshot();

        $refused = $this->assertRefused(fn () => $this->providers()->createProfile($admin, $account, 'إرشاد ديني وروحي'), 'user_id');

        $this->assertSame($message, $refused->errors['user_id']);
        $this->assertSame($before, $this->fullSnapshot());
    }

    public function test_a_deleted_account_is_refused(): void
    {
        $admin = $this->admin();
        $ghost = User::factory()->make(['id' => 999999]);

        $this->assertSame('الحساب غير موجود.', $this->assertRefused(
            fn () => $this->providers()->createProfile($admin, $ghost, 'إرشاد ديني وروحي'), 'user_id',
        )->errors['user_id']);
        $this->assertSame(0, ServiceProvider::query()->count());
    }

    public function test_an_account_cannot_get_a_second_profile(): void
    {
        $admin = $this->admin();
        $account = User::factory()->create();
        $this->providers()->createProfile($admin, $account, 'إرشاد ديني وروحي');
        $before = $this->fullSnapshot();

        $this->assertSame('لهذا الحساب ملف مقدم خدمة.', $this->assertRefused(
            fn () => $this->providers()->createProfile($admin, $account, 'تخصص آخر'), 'user_id',
        )->errors['user_id']);
        $this->assertSame($before, $this->fullSnapshot());
    }

    public function test_losing_a_race_for_the_same_account_gives_the_duplicate_message(): void
    {
        $admin = $this->admin();
        $account = User::factory()->create();
        $before = $this->fullSnapshot();

        // Another request commits a profile for the account between the check and the insert.
        Event::listen('eloquent.creating: '.ServiceProvider::class, function () use ($account) {
            DB::table('service_providers')->insert(['user_id' => $account->id, 'specialization' => 'منافس']);
        });

        $this->assertSame('لهذا الحساب ملف مقدم خدمة.', $this->assertRefused(
            fn () => $this->providers()->createProfile($admin, $account, 'إرشاد ديني وروحي'), 'user_id',
        )->errors['user_id']);
        $this->assertSame($before, $this->fullSnapshot());
    }

    public function test_other_unique_violations_are_rethrown(): void
    {
        $admin = $this->admin();
        $account = User::factory()->create();

        Event::listen('eloquent.creating: '.ServiceProvider::class, function () {
            throw new UniqueConstraintViolationException('sqlite', 'insert into "x"', [], new PDOException('UNIQUE constraint failed: users.email'));
        });

        $this->expectException(UniqueConstraintViolationException::class);

        $this->providers()->createProfile($admin, $account, 'إرشاد ديني وروحي');
    }

    /**
     * @return array<string, array{0: mixed}>
     */
    public static function invalidSpecializations(): array
    {
        return [
            'missing' => [null],
            'empty' => [''],
            'not a string' => [['فقه']],
            '2 characters' => ['فق'],
            '2 characters after trimming' => ["  فق \u{00A0}"],
            '151 characters' => [str_repeat('ف', 151)],
        ];
    }

    #[DataProvider('invalidSpecializations')]
    public function test_an_invalid_specialization_is_refused(mixed $specialization): void
    {
        $admin = $this->admin();
        $profile = $this->providers()->createProfile($admin, User::factory()->create(), 'إرشاد ديني وروحي');
        $account = User::factory()->create();
        $before = $this->fullSnapshot();

        $this->assertRefused(fn () => $this->providers()->createProfile($admin, $account, $specialization), 'specialization');
        $this->assertRefused(fn () => $this->providers()->updateSpecialization($admin, $profile, $specialization), 'specialization');

        $this->assertSame($before, $this->fullSnapshot());
    }

    public function test_specializations_of_3_and_150_characters_are_accepted(): void
    {
        $admin = $this->admin();

        $short = $this->providers()->createProfile($admin, User::factory()->create(), 'فقه');
        $long = $this->providers()->createProfile($admin, User::factory()->create(), '  '.str_repeat('ف', 150).'  ');

        $this->assertSame('فقه', $short->fresh()->specialization);
        $this->assertSame(str_repeat('ف', 150), $long->fresh()->specialization);
    }

    public function test_editing_changes_the_specialization_only_and_records_old_and_new(): void
    {
        $admin = $this->admin();
        $account = User::factory()->create();
        $profile = $this->providers()->createProfile($admin, $account, 'إرشاد ديني وروحي');
        $stale = ServiceProvider::query()->findOrFail($profile->id);

        $this->providers()->updateSpecialization($admin, $profile, 'فقه المريض');
        $this->providers()->updateSpecialization($admin, $stale, 'فقه المرافق');

        $fresh = $profile->fresh();
        $this->assertSame('فقه المرافق', $fresh->specialization);
        $this->assertSame($account->id, $fresh->user_id);
        $entry = $this->lastAudit();
        $this->assertSame(AuditAction::ProviderUpdated, $entry->action);
        $this->assertSame(['specialization' => ['old' => 'فقه المريض', 'new' => 'فقه المرافق']], $entry->changes);
    }

    public function test_the_account_of_a_profile_cannot_be_changed(): void
    {
        $admin = $this->admin();
        $account = User::factory()->create();
        $profile = $this->providers()->createProfile($admin, $account, 'إرشاد ديني وروحي');
        $other = User::factory()->create();

        $profile->fill(['user_id' => $other->id]);
        $this->providers()->updateSpecialization($admin, $profile, 'فقه المريض');

        $this->assertSame($account->id, $profile->fresh()->user_id);
        $this->assertArrayNotHasKey('user_id', $this->lastAudit()->changes);
    }

    public function test_an_edit_that_changes_nothing_writes_and_records_nothing(): void
    {
        $admin = $this->admin();
        $profile = $this->providers()->createProfile($admin, User::factory()->create(), 'إرشاد ديني وروحي');
        DB::table('service_providers')->update(['updated_at' => '2026-01-01 00:00:00']);
        $before = $this->fullSnapshot();

        $result = $this->providers()->updateSpecialization($admin, $profile, "  إرشاد ديني وروحي\u{200B}");

        $this->assertFalse($result->wasChanged());
        $this->assertSame($before, $this->fullSnapshot());
    }

    public function test_a_suspended_providers_specialization_can_still_be_edited(): void
    {
        $admin = $this->admin();
        $account = User::factory()->create();
        $profile = $this->providers()->createProfile($admin, $account, 'إرشاد ديني وروحي');
        $account->update(['status' => AccountStatus::Suspended]);

        $this->providers()->updateSpecialization($admin, $profile, 'فقه المريض');

        $this->assertSame('فقه المريض', $profile->fresh()->specialization);
        $this->assertSame(AccountStatus::Suspended, $account->fresh()->status);
    }

    public function test_a_save_cancelled_without_an_exception_rolls_back(): void
    {
        $admin = $this->admin();
        $profile = $this->providers()->createProfile($admin, User::factory()->create(), 'إرشاد ديني وروحي');
        $account = User::factory()->create();
        $before = $this->fullSnapshot();

        Event::listen('eloquent.saving: '.ServiceProvider::class, fn () => false);

        foreach ([
            fn () => $this->providers()->createProfile($admin, $account, 'إرشاد ديني وروحي'),
            fn () => $this->providers()->updateSpecialization($admin, $profile, 'فقه المريض'),
        ] as $operation) {
            try {
                $operation();
                $this->fail('A cancelled save was treated as a success.');
            } catch (LogicException) {
                $this->assertSame($before, $this->fullSnapshot());
            }
        }
    }

    public function test_a_failing_audit_entry_rolls_back(): void
    {
        $admin = $this->admin();
        $profile = $this->providers()->createProfile($admin, User::factory()->create(), 'إرشاد ديني وروحي');
        $account = User::factory()->create();
        $before = $this->fullSnapshot();

        Event::listen('eloquent.creating: '.AuditLog::class, fn () => throw new RuntimeException('audit store unavailable'));

        foreach ([
            fn () => $this->providers()->createProfile($admin, $account, 'إرشاد ديني وروحي'),
            fn () => $this->providers()->updateSpecialization($admin, $profile, 'فقه المريض'),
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

    public function test_there_is_no_profile_delete_operation(): void
    {
        foreach (['delete', 'destroy', 'deleteProfile', 'removeProfile'] as $method) {
            $this->assertFalse(method_exists($this->providers(), $method), $method);
        }
    }
}
