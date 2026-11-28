<?php

namespace Tests\Feature\Catalog;

use App\AccountStatus;
use App\Models\User;
use App\UserRole;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Gate;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The manage-services gate (ANIS-DEV-DEC-004) and the roles allowed to hold a
 * service provider profile (SVC-DEC-03). The existing gates are unchanged.
 */
class CatalogAuthorizationTest extends TestCase
{
    use LazilyRefreshDatabase;

    /**
     * @return array<string, array{0: UserRole, 1: AccountStatus, 2: bool}>
     */
    public static function accounts(): array
    {
        $cases = [];

        foreach (UserRole::cases() as $role) {
            foreach (AccountStatus::cases() as $status) {
                $cases["{$role->value} {$status->value}"] = [$role, $status, $role === UserRole::Admin && $status === AccountStatus::Active];
            }
        }

        return $cases;
    }

    #[DataProvider('accounts')]
    public function test_only_an_active_admin_may_manage_services(UserRole $role, AccountStatus $status, bool $allowed): void
    {
        $user = User::factory()->role($role)->create(['status' => $status]);

        $this->assertSame($allowed, Gate::forUser($user)->allows('manage-services'));
    }

    public function test_the_existing_gates_keep_their_rules(): void
    {
        $suspendedAdmin = User::factory()->admin()->suspended()->create();
        $guide = User::factory()->create();

        $this->assertTrue(Gate::forUser($suspendedAdmin)->allows('manage-team'));
        $this->assertTrue(Gate::forUser($suspendedAdmin)->allows('manage-whatsapp'));
        $this->assertFalse(Gate::forUser($guide)->allows('manage-team'));
        $this->assertFalse(Gate::forUser($guide)->allows('manage-whatsapp'));
    }

    public function test_only_guides_and_fiqh_consultants_can_provide_services(): void
    {
        $allowed = array_values(array_filter(UserRole::cases(), fn (UserRole $role) => $role->canProvideServices()));

        $this->assertSame([UserRole::Guide, UserRole::Fiqh], $allowed);
    }

    public function test_the_roles_are_unchanged(): void
    {
        $this->assertSame(
            ['patient', 'companion', 'guide', 'fiqh', 'medical', 'legal', 'admin'],
            array_map(fn (UserRole $role) => $role->value, UserRole::cases()),
        );
        $this->assertSame(['active', 'pending', 'suspended'], array_map(fn (AccountStatus $status) => $status->value, AccountStatus::cases()));
    }

    public function test_in_person_delivery_is_disabled_by_default(): void
    {
        $this->assertFalse(config('services_catalog.in_person_enabled'));
    }
}
