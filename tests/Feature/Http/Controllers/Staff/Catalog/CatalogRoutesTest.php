<?php

namespace Tests\Feature\Http\Controllers\Staff\Catalog;

use App\AccountStatus;
use App\Models\AuditLog;
use App\Models\Service;
use App\Models\ServiceProvider;
use App\Models\User;
use App\UserRole;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\CatalogTesting;
use Tests\TestCase;

/**
 * The catalog routes (B4): names, methods, middleware, and who may reach them.
 * Every route, reading or writing, needs an active administrator.
 */
class CatalogRoutesTest extends TestCase
{
    use CatalogTesting, LazilyRefreshDatabase;

    private const ROUTES = [
        'staff.services.index' => ['GET', 'staff/services'],
        'staff.services.create' => ['GET', 'staff/services/create'],
        'staff.services.store' => ['POST', 'staff/services'],
        'staff.services.show' => ['GET', 'staff/services/{service}'],
        'staff.services.edit' => ['GET', 'staff/services/{service}/edit'],
        'staff.services.update' => ['PUT', 'staff/services/{service}'],
        'staff.services.activate' => ['POST', 'staff/services/{service}/activate'],
        'staff.services.deactivate' => ['POST', 'staff/services/{service}/deactivate'],
        'staff.services.move' => ['POST', 'staff/services/{service}/move'],
        'staff.providers.index' => ['GET', 'staff/providers'],
        'staff.providers.create' => ['GET', 'staff/providers/create'],
        'staff.providers.store' => ['POST', 'staff/providers'],
        'staff.providers.show' => ['GET', 'staff/providers/{provider}'],
        'staff.providers.update' => ['PUT', 'staff/providers/{provider}'],
        'staff.eligibilities.store' => ['POST', 'staff/eligibilities'],
        'staff.eligibilities.destroy' => ['DELETE', 'staff/services/{service}/providers/{provider}'],
    ];

    public function test_the_catalog_routes_have_the_designed_names_methods_and_middleware(): void
    {
        foreach (self::ROUTES as $name => [$method, $uri]) {
            $route = Route::getRoutes()->getByName($name);

            $this->assertNotNull($route, $name);
            $this->assertSame($uri, $route->uri(), $name);
            $this->assertContains($method, $route->methods(), $name);
            $this->assertSame(['web', 'auth', 'role:staff', 'can:manage-services'], $route->gatherMiddleware(), $name);
        }
    }

    public function test_there_is_no_other_catalog_route_and_no_delete_route_for_services_or_profiles(): void
    {
        $catalog = collect(Route::getRoutes()->getRoutes())->filter(fn (RoutingRoute $route) => str_starts_with($route->uri(), 'staff/services') || str_starts_with($route->uri(), 'staff/providers') || str_starts_with($route->uri(), 'staff/eligibilities'));

        $this->assertEqualsCanonicalizing(array_keys(self::ROUTES), $catalog->map(fn (RoutingRoute $route) => $route->getName())->values()->all());

        $deletes = $catalog->filter(fn (RoutingRoute $route) => in_array('DELETE', $route->methods(), true))->map(fn (RoutingRoute $route) => $route->getName())->values()->all();
        $this->assertSame(['staff.eligibilities.destroy'], $deletes);
    }

    public function test_no_read_route_changes_data_and_no_write_route_answers_get(): void
    {
        foreach (self::ROUTES as $name => [$method]) {
            $route = Route::getRoutes()->getByName($name);

            if ($method === 'GET') {
                $this->assertSame(['GET', 'HEAD'], $route->methods(), $name);
            } else {
                $this->assertNotContains('GET', $route->methods(), $name);
            }
        }
    }

    public function test_no_public_or_api_route_exposes_the_catalog(): void
    {
        foreach (Route::getRoutes()->getRoutes() as $route) {
            $uri = $route->uri();

            if (str_contains($uri, 'service') || str_contains($uri, 'provider') || str_contains($uri, 'eligibilit')) {
                $this->assertStringStartsWith('staff/', $uri);
                $this->assertContains('can:manage-services', $route->gatherMiddleware(), $uri);
            }
        }
    }

    public function test_an_active_admin_can_open_every_read_route(): void
    {
        [$service, $profile] = $this->records();
        $admin = $this->admin();

        foreach ($this->readUrls($service, $profile) as $url) {
            $this->actingAs($admin)->get($url)->assertOk();
        }
    }

    public function test_guests_are_sent_to_the_staff_login(): void
    {
        [$service, $profile] = $this->records();

        foreach ($this->allRequests($service, $profile) as [$method, $url]) {
            $this->call($method, $url)->assertRedirect(route('staff.login'));
        }
    }

    public function test_beneficiaries_are_sent_to_their_portal(): void
    {
        [$service, $profile] = $this->records();
        $patient = User::factory()->patient()->create();

        foreach ($this->allRequests($service, $profile) as [$method, $url]) {
            $this->actingAs($patient)->call($method, $url)->assertRedirect(route('portal'));
        }

        $this->assertSame(1, AuditLog::query()->count(), 'Only the setup was audited.');
    }

    /**
     * @return array<string, array{0: UserRole}>
     */
    public static function staffWithoutPermission(): array
    {
        return [
            'guide' => [UserRole::Guide],
            'fiqh' => [UserRole::Fiqh],
            'medical' => [UserRole::Medical],
            'legal' => [UserRole::Legal],
        ];
    }

    #[DataProvider('staffWithoutPermission')]
    public function test_staff_without_the_permission_get_403_even_with_invalid_input(UserRole $role): void
    {
        [$service, $profile] = $this->records();
        $member = User::factory()->role($role)->create();
        $before = $this->catalogState();

        foreach ($this->allRequests($service, $profile, invalid: true) as [$method, $url, $data]) {
            $this->actingAs($member)->call($method, $url, $data)->assertForbidden()->assertSessionHasNoErrors();
        }

        $this->assertSame($before, $this->catalogState());
    }

    /**
     * @return array<string, array{0: AccountStatus}>
     */
    public static function inactiveAdmins(): array
    {
        return ['suspended' => [AccountStatus::Suspended], 'pending' => [AccountStatus::Pending]];
    }

    #[DataProvider('inactiveAdmins')]
    public function test_inactive_admins_are_signed_out_and_change_nothing(AccountStatus $status): void
    {
        [$service, $profile] = $this->records();
        $admin = User::factory()->admin()->create(['status' => $status]);
        $before = $this->catalogState();

        foreach ($this->allRequests($service, $profile) as [$method, $url, $data]) {
            $this->actingAs($admin)->call($method, $url, $data)->assertRedirect(route('staff.login'));
            $this->assertGuest();
        }

        $this->assertSame($before, $this->catalogState());
    }

    public function test_unknown_ids_give_404(): void
    {
        $admin = $this->admin();

        foreach ([
            ['GET', '/staff/services/999999'],
            ['GET', '/staff/services/999999/edit'],
            ['PUT', '/staff/services/999999'],
            ['POST', '/staff/services/999999/activate'],
            ['POST', '/staff/services/999999/deactivate'],
            ['POST', '/staff/services/999999/move'],
            ['GET', '/staff/providers/999999'],
            ['PUT', '/staff/providers/999999'],
            ['DELETE', '/staff/services/999999/providers/999999'],
            ['GET', '/staff/services/abc'],
        ] as [$method, $url]) {
            $this->actingAs($admin)->call($method, $url)->assertNotFound();
        }
    }

    public function test_writes_without_a_csrf_token_are_refused(): void
    {
        [$service, $profile] = $this->records();
        $admin = $this->admin();
        $before = $this->catalogState();
        // CSRF checks are skipped only in the "testing" environment.
        $this->app->detectEnvironment(fn () => 'local');

        foreach ($this->allRequests($service, $profile) as [$method, $url, $data]) {
            if ($method !== 'GET') {
                $this->actingAs($admin)->call($method, $url, $data)->assertStatus(419);
            }
        }

        $this->assertSame($before, $this->catalogState());
    }

    public function test_the_existing_staff_routes_keep_their_protection(): void
    {
        $guide = User::factory()->create();

        $this->actingAs($guide)->get(route('staff.team'))->assertForbidden();
        $this->actingAs($guide)->get(route('staff.whatsapp'))->assertForbidden();
        $this->actingAs($guide)->get(route('staff.dashboard'))->assertOk();
        $this->actingAs($this->admin())->get(route('staff.team'))->assertOk();
    }

    private ?User $account = null;

    /**
     * @return array{0: Service, 1: ServiceProvider}
     */
    private function records(): array
    {
        $service = $this->createService();
        $this->account = User::factory()->create();

        return [$service, ServiceProvider::factory()->create()];
    }

    /**
     * Catalog rows, profiles and links. Accounts are left out: signing an inactive
     * account out rewrites its remember token, which is not a catalog change.
     *
     * @return array<string, mixed>
     */
    private function catalogState(): array
    {
        $state = $this->fullSnapshot();
        unset($state['users']);

        return $state;
    }

    /**
     * @return list<string>
     */
    private function readUrls(Service $service, ServiceProvider $profile): array
    {
        return [
            route('staff.services.index'),
            route('staff.services.create'),
            route('staff.services.show', $service),
            route('staff.services.edit', $service),
            route('staff.providers.index'),
            route('staff.providers.create'),
            route('staff.providers.show', $profile),
        ];
    }

    /**
     * Every catalog route with data an admin would send (or invalid data).
     *
     * @return list<array{0: string, 1: string, 2: array<string, mixed>}>
     */
    private function allRequests(Service $service, ServiceProvider $profile, bool $invalid = false): array
    {
        $serviceData = $invalid ? ['name' => '', 'duration_minutes' => 7] : $this->serviceData(['name' => 'خدمة من الطلب (تجريبي)']);
        $reason = ['reason' => $invalid ? 'قصير' : 'سبب صالح لإجراء العملية.'];

        return [
            ...array_map(fn (string $url) => ['GET', $url, []], $this->readUrls($service, $profile)),
            ['POST', route('staff.services.store'), $serviceData],
            ['PUT', route('staff.services.update', $service), $serviceData],
            ['POST', route('staff.services.activate', $service), []],
            ['POST', route('staff.services.deactivate', $service), $reason],
            ['POST', route('staff.services.move', $service), ['direction' => $invalid ? 'sideways' : 'down']],
            ['POST', route('staff.providers.store'), ['user_id' => $invalid ? 'x' : $this->account->id, 'specialization' => $invalid ? '' : 'إرشاد ديني وروحي']],
            ['PUT', route('staff.providers.update', $profile), ['specialization' => $invalid ? '' : 'فقه المريض']],
            ['POST', route('staff.eligibilities.store'), ['service_id' => $invalid ? 'x' : $service->id, 'service_provider_id' => $profile->id]],
            ['DELETE', route('staff.eligibilities.destroy', [$service, $profile]), $reason],
        ];
    }
}
