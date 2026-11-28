<?php

namespace Tests\Feature\Catalog;

use App\AccountStatus;
use App\Models\Service;
use App\Models\User;
use App\UserRole;
use Closure;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\CatalogTesting;
use Tests\TestCase;

/**
 * The acting account is re-read under lock inside every write (REV-TD-02):
 * the instance loaded for the request is never trusted.
 */
class ServiceManagerAuthorizationTest extends TestCase
{
    use CatalogTesting, LazilyRefreshDatabase;

    /**
     * Each operation would succeed for an active admin: the active service can be
     * deactivated, edited and moved down, and the inactive one can be activated.
     *
     * @return array<string, array{0: Closure(self, User, Service, Service): mixed}>
     */
    public static function operations(): array
    {
        return [
            'create' => [fn (self $test, User $actor) => $test->manager()->create($actor, $test->serviceData(['name' => 'خدمة جديدة (تجريبي)']))],
            'update' => [fn (self $test, User $actor, Service $active) => $test->manager()->update($actor, $active, $test->serviceData(['duration_minutes' => 60]))],
            'activate' => [fn (self $test, User $actor, Service $active, Service $inactive) => $test->manager()->activate($actor, $inactive)],
            'deactivate' => [fn (self $test, User $actor, Service $active) => $test->manager()->deactivate($actor, $active, 'سبب صالح لإيقاف الخدمة.')],
            'move' => [fn (self $test, User $actor, Service $active) => $test->manager()->move($actor, $active, 'down')],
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
            'medical' => [UserRole::Medical, AccountStatus::Active],
            'patient' => [UserRole::Patient, AccountStatus::Active],
            'suspended admin' => [UserRole::Admin, AccountStatus::Suspended],
            'pending admin' => [UserRole::Admin, AccountStatus::Pending],
        ];
    }

    #[DataProvider('unauthorisedAccounts')]
    public function test_accounts_without_the_permission_are_refused_every_operation(UserRole $role, AccountStatus $status): void
    {
        $actor = User::factory()->role($role)->create(['status' => $status]);

        foreach (self::operations() as $name => [$operation]) {
            [$active, $inactive] = $this->twoServices();
            $before = $this->catalogSnapshot();

            $this->assertNotAuthorized(fn () => $operation($this, $actor, $active, $inactive));
            $this->assertSame($before, $this->catalogSnapshot(), $name);
        }
    }

    /**
     * @return array<string, array{0: array<string, mixed>}>
     */
    public static function lostPermissions(): array
    {
        return [
            'suspended after loading' => [['status' => AccountStatus::Suspended->value]],
            'demoted after loading' => [['role' => UserRole::Guide->value]],
        ];
    }

    #[DataProvider('lostPermissions')]
    public function test_an_admin_who_lost_the_permission_after_loading_is_refused(array $change): void
    {
        $admin = $this->admin();

        foreach (self::operations() as $name => [$operation]) {
            DB::table('users')->where('id', $admin->id)->update(['status' => 'active', 'role' => 'admin']);
            [$active, $inactive] = $this->twoServices();
            $before = $this->catalogSnapshot();

            // The instance still says active admin; the database no longer does.
            DB::table('users')->where('id', $admin->id)->update($change);
            $this->assertTrue($admin->isActive());
            $this->assertSame(UserRole::Admin, $admin->role);

            $this->assertNotAuthorized(fn () => $operation($this, $admin, $active, $inactive));
            $this->assertSame($before, $this->catalogSnapshot(), $name);
        }
    }

    public function test_the_same_operations_succeed_for_an_active_admin(): void
    {
        $admin = $this->admin();

        foreach (self::operations() as $name => [$operation]) {
            [$active, $inactive] = $this->twoServices();

            $this->assertNotNull($operation($this, $admin, $active, $inactive), $name);
        }
    }

    public function test_a_deleted_actor_is_refused(): void
    {
        $ghost = User::factory()->admin()->make(['id' => 999999]);

        $this->assertNotAuthorized(fn () => $this->manager()->create($ghost, $this->serviceData()));
        $this->assertSame(0, Service::query()->count());
    }

    private function assertNotAuthorized(Closure $operation): void
    {
        $refused = $this->assertRefused($operation, 'catalog');

        $this->assertSame('لم تعد لديك صلاحية إدارة الخدمات.', $refused->errors['catalog']);
    }

    /**
     * An active service followed by an inactive one, created by a separate admin.
     *
     * @return array{0: Service, 1: Service}
     */
    private function twoServices(): array
    {
        $owner = $this->admin();
        $suffix = bin2hex(random_bytes(3));
        $active = $this->manager()->create($owner, $this->serviceData(['name' => "الأولى {$suffix} (تجريبي)"]));
        $inactive = $this->manager()->create($owner, $this->serviceData(['name' => "الثانية {$suffix} (تجريبي)"]));
        $this->manager()->activate($owner, $active);

        return [$active, $inactive];
    }
}
