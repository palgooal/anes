<?php

namespace Tests\Feature\Catalog;

use App\AccountStatus;
use App\Models\Service;
use App\Models\ServiceProvider;
use App\Models\User;
use App\UserRole;
use Closure;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\CatalogTesting;
use Tests\TestCase;

/**
 * ProviderManager re-reads the acting account under lock in every write
 * (REV-TD-02): the instance loaded for the request is not trusted.
 */
class ProviderManagerAuthorizationTest extends TestCase
{
    use CatalogTesting, LazilyRefreshDatabase;

    /**
     * Each operation would succeed for an active admin.
     *
     * @return array<string, array{0: Closure(self, User, array{service: Service, linked: ServiceProvider, free: ServiceProvider, account: User}): mixed}>
     */
    public static function operations(): array
    {
        return [
            'create profile' => [fn (self $test, User $actor, array $s) => $test->providers()->createProfile($actor, $s['account'], 'إرشاد ديني وروحي')],
            'update specialization' => [fn (self $test, User $actor, array $s) => $test->providers()->updateSpecialization($actor, $s['linked'], 'فقه المريض')],
            'grant' => [fn (self $test, User $actor, array $s) => $test->providers()->grant($actor, $s['service'], $s['free'])],
            'revoke' => [fn (self $test, User $actor, array $s) => $test->providers()->revoke($actor, $s['service'], $s['linked'], 'سبب صالح لإزالة الرابط.') ?? true],
        ];
    }

    /**
     * @return array<string, array{0: UserRole, 1: AccountStatus}>
     */
    public static function unauthorisedAccounts(): array
    {
        return [
            'guide' => [UserRole::Guide, AccountStatus::Active],
            'fiqh' => [UserRole::Fiqh, AccountStatus::Active],
            'legal' => [UserRole::Legal, AccountStatus::Active],
            'companion' => [UserRole::Companion, AccountStatus::Active],
            'suspended admin' => [UserRole::Admin, AccountStatus::Suspended],
            'pending admin' => [UserRole::Admin, AccountStatus::Pending],
        ];
    }

    #[DataProvider('unauthorisedAccounts')]
    public function test_accounts_without_the_permission_are_refused(UserRole $role, AccountStatus $status): void
    {
        $actor = User::factory()->role($role)->create(['status' => $status]);

        foreach (self::operations() as $name => [$operation]) {
            $setup = $this->fixture();
            $before = $this->fullSnapshot();

            $this->assertNotAuthorized(fn () => $operation($this, $actor, $setup));
            $this->assertSame($before, $this->fullSnapshot(), $name);
        }
    }

    /**
     * @return array<string, array{0: array<string, string>}>
     */
    public static function lostPermissions(): array
    {
        return [
            'suspended after loading' => [['status' => 'suspended']],
            'demoted after loading' => [['role' => 'guide']],
        ];
    }

    /**
     * @param  array<string, string>  $change
     */
    #[DataProvider('lostPermissions')]
    public function test_an_admin_who_lost_the_permission_after_loading_is_refused(array $change): void
    {
        $admin = $this->admin();

        foreach (self::operations() as $name => [$operation]) {
            DB::table('users')->where('id', $admin->id)->update(['status' => 'active', 'role' => 'admin']);
            $setup = $this->fixture();
            DB::table('users')->where('id', $admin->id)->update($change);
            $before = $this->fullSnapshot();

            $this->assertTrue($admin->isActive());
            $this->assertNotAuthorized(fn () => $operation($this, $admin, $setup));
            $this->assertSame($before, $this->fullSnapshot(), $name);
        }
    }

    public function test_the_same_operations_succeed_for_an_active_admin(): void
    {
        $admin = $this->admin();

        foreach (self::operations() as $name => [$operation]) {
            $this->assertNotNull($operation($this, $admin, $this->fixture()), $name);
        }
    }

    public function test_service_operations_still_work_after_provider_operations(): void
    {
        $admin = $this->admin();
        $this->createService($admin, ['name' => 'خدمة سابقة (تجريبي)']);
        $setup = $this->fixture();
        $this->providers()->revoke($admin, $setup['service'], $setup['linked'], 'سبب صالح لإزالة الرابط.');

        $this->manager()->activate($admin, $setup['service']);
        $this->manager()->move($admin, $setup['service'], 'up');

        $this->assertTrue($setup['service']->fresh()->is_active);
    }

    private function assertNotAuthorized(Closure $operation): void
    {
        $this->assertSame('لم تعد لديك صلاحية إدارة الخدمات.', $this->assertRefused($operation, 'catalog')->errors['catalog']);
    }

    /**
     * A service, a linked profile, an unlinked profile and an account without a
     * profile, all prepared by a separate admin.
     *
     * @return array{service: Service, linked: ServiceProvider, free: ServiceProvider, account: User}
     */
    private function fixture(): array
    {
        $owner = $this->admin();
        $service = $this->createService($owner, ['name' => 'خدمة '.bin2hex(random_bytes(3)).' (تجريبي)']);
        $linked = $this->providers()->createProfile($owner, User::factory()->create(), 'إرشاد ديني وروحي');
        $free = $this->providers()->createProfile($owner, User::factory()->role(UserRole::Fiqh)->create(), 'فقه المريض');
        $this->providers()->grant($owner, $service, $linked);

        return ['service' => $service, 'linked' => $linked, 'free' => $free, 'account' => User::factory()->create()];
    }
}
