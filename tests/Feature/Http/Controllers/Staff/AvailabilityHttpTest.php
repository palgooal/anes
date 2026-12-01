<?php

namespace Tests\Feature\Http\Controllers\Staff;

use App\Http\Controllers\Staff\Catalog\CatalogFailureMessages;
use App\Models\AvailabilityBlock;
use App\Models\AvailabilityRule;
use App\Models\ServiceProvider;
use App\Models\User;
use App\Services\Availability\AvailabilityService;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use PDOException;
use Tests\TestCase;

/**
 * The availability screens (simplified E1): routes and permission, the forms,
 * the ended-rules toggle (AVL-FR-07) and how refusals reach the user.
 */
class AvailabilityHttpTest extends TestCase
{
    use LazilyRefreshDatabase;

    private User $admin;

    private ServiceProvider $provider;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-12-01 06:00:00', 'UTC'));
        $this->admin = User::factory()->admin()->create();
        $this->provider = ServiceProvider::factory()->create();
    }

    public function test_every_availability_route_needs_permission_and_only_administrators_close(): void
    {
        $routes = collect(Route::getRoutes()->getRoutes())->filter(fn ($route) => str_starts_with($route->uri(), 'staff/availability'));

        $this->assertCount(12, $routes);

        foreach ($routes as $route) {
            $manage = $route->getName() === 'staff.availability.closures.store' ? ['can:manage-availability'] : [];
            $this->assertSame(['web', 'auth', 'role:staff', 'can:use-availability', ...$manage], $route->gatherMiddleware(), $route->uri());
        }

        $this->get(route('staff.availability.index'))->assertRedirect();
        $this->actingAs(User::factory()->create())->get(route('staff.availability.index'))->assertForbidden();
        $suspended = $this->actingAs(User::factory()->admin()->suspended()->create())->get(route('staff.availability.index'));
        $this->assertContains($suspended->getStatusCode(), [302, 403], 'A suspended administrator never reaches the page.');
        $this->actingAs(User::factory()->create())
            ->post(route('staff.availability.rules.store', $this->provider), $this->rule())->assertForbidden();
        $this->assertSame(0, AvailabilityRule::query()->count());
    }

    public function test_the_pages_render_and_link_from_the_services_area(): void
    {
        $this->actingAs($this->admin)->get(route('staff.services.index'))->assertOk()
            ->assertSee('href="'.route('staff.availability.index').'"', false)
            ->assertSee('href="'.route('staff.availability.closures').'"', false);

        $this->actingAs($this->admin)->get(route('staff.availability.index'))->assertOk()->assertSee($this->provider->user->name);
        $this->actingAs($this->admin)->get(route('staff.availability.show', $this->provider))->assertOk()
            ->assertSee('لا توجد فترات أسبوعية')->assertSee('لا يُسجَّل سبب الإجازة');
        $this->actingAs($this->admin)->get(route('staff.availability.closures'))->assertOk()->assertSee('لا توجد إغلاقات');
    }

    public function test_an_admin_adds_edits_and_deletes_a_rule_through_the_forms(): void
    {
        $this->actingAs($this->admin)->post(route('staff.availability.rules.store', $this->provider), $this->rule())
            ->assertRedirect(route('staff.availability.show', $this->provider))->assertSessionHas('status');
        $rule = AvailabilityRule::query()->sole();

        $this->actingAs($this->admin)->get(route('staff.availability.rules.edit', $rule))->assertOk()->assertSee('value="09:00"', false);
        $this->actingAs($this->admin)->put(route('staff.availability.rules.update', $rule), $this->rule(['end_time' => '12:00']))->assertRedirect();
        $this->assertSame('12:00', $rule->fresh()->endTime());

        $this->actingAs($this->admin)->delete(route('staff.availability.rules.destroy', $rule))->assertRedirect();
        $this->assertModelMissing($rule);
    }

    public function test_a_refused_rule_returns_to_the_form_with_its_message_and_input(): void
    {
        $this->actingAs($this->admin)->from(route('staff.availability.show', $this->provider))
            ->post(route('staff.availability.rules.store', $this->provider), $this->rule(['start_time' => '10:03']))
            ->assertRedirect(route('staff.availability.show', $this->provider))
            ->assertSessionHasErrors(['start_time' => AvailabilityService::ERR_STEP])
            ->assertSessionHasInput('start_time', '10:03');

        $this->actingAs($this->admin)->from(route('staff.availability.show', $this->provider))->followingRedirects()
            ->post(route('staff.availability.rules.store', $this->provider), $this->rule(['start_time' => '10:03']))
            ->assertOk()->assertSee(AvailabilityService::ERR_STEP)->assertSee('value="10:03"', false);
    }

    public function test_ended_rules_are_hidden_until_asked_for_and_kept(): void
    {
        $service = app(AvailabilityService::class);
        $service->createRule($this->admin, $this->provider, $this->rule(['effective_from' => '2026-11-01', 'effective_to' => '2026-11-15', 'start_time' => '15:00', 'end_time' => '16:00']));
        $service->createRule($this->admin, $this->provider, $this->rule());

        $this->actingAs($this->admin)->get(route('staff.availability.show', $this->provider))->assertOk()
            ->assertSee('09:00–13:00')->assertDontSee('15:00–16:00')->assertSee('إظهار الفترات المنتهية (1)');

        $this->actingAs($this->admin)->get(route('staff.availability.show', [$this->provider, 'ended' => 1]))->assertOk()
            ->assertSee('15:00–16:00')->assertSee('منتهية');
        $this->assertSame(2, AvailabilityRule::query()->count());
    }

    public function test_leave_and_closures_through_the_forms(): void
    {
        $this->actingAs($this->admin)->post(route('staff.availability.leave.store', $this->provider), ['shape' => 'partial', 'date' => '2026-12-06', 'start_time' => '10:00', 'end_time' => '11:00'])
            ->assertRedirect(route('staff.availability.show', $this->provider));
        $this->actingAs($this->admin)->get(route('staff.availability.show', $this->provider))->assertSee('2026-12-06 من 10:00 إلى 11:00');

        $this->actingAs($this->admin)->post(route('staff.availability.closures.store'), ['start_date' => '2026-12-07', 'end_date' => '2026-12-08', 'reason' => 'إغلاق عام بمناسبة رسمية.'])
            ->assertRedirect(route('staff.availability.closures'));
        $closure = AvailabilityBlock::query()->whereNull('service_provider_id')->sole();
        $this->actingAs($this->admin)->get(route('staff.availability.closures'))->assertSee('2026-12-07 إلى 2026-12-08')->assertSee('إغلاق عام بمناسبة رسمية.');

        $this->actingAs($this->admin)->get(route('staff.availability.blocks.edit', $closure))->assertOk()->assertSee('إغلاق عام بمناسبة رسمية.');
        $this->actingAs($this->admin)->put(route('staff.availability.blocks.update', $closure), ['start_date' => '2026-12-07', 'end_date' => '2026-12-09', 'reason' => 'إغلاق عام بمناسبة رسمية.'])
            ->assertRedirect(route('staff.availability.closures'));
        $this->assertSame('2026-12-09', $closure->fresh()->end_date->format('Y-m-d'));

        $this->actingAs($this->admin)->delete(route('staff.availability.blocks.destroy', $closure))->assertRedirect(route('staff.availability.closures'));
        $this->assertModelMissing($closure);
    }

    public function test_an_operational_database_failure_shows_the_general_message_and_keeps_nothing(): void
    {
        DB::connection()->beforeExecuting(function (string $query) {
            if (str_starts_with(ltrim($query), 'insert into "availability_rules"') || str_starts_with(ltrim($query), 'insert into `availability_rules`')) {
                // A full storage: SQLite 13, MySQL/MariaDB 1114 (OperationalFailure).
                $code = DB::connection()->getDriverName() === 'sqlite' ? 13 : 1114;
                $pdo = new class($code) extends PDOException
                {
                    public function __construct(int $code)
                    {
                        parent::__construct("SQLSTATE[HY000]: General error: {$code} storage is full");
                        $this->code = 'HY000';
                        $this->errorInfo = ['HY000', $code, 'storage is full'];
                    }
                };

                throw new QueryException(DB::getDefaultConnection(), $query, [], $pdo);
            }
        });

        $this->actingAs($this->admin)->from(route('staff.availability.show', $this->provider))
            ->post(route('staff.availability.rules.store', $this->provider), $this->rule())
            ->assertRedirect(route('staff.availability.show', $this->provider))
            ->assertSessionHasErrors(['availability' => CatalogFailureMessages::SAVE_FAILED]);

        $this->assertSame(0, AvailabilityRule::query()->count());
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function rule(array $overrides = []): array
    {
        return array_merge([
            'form' => 'rule',
            'weekday' => '0',
            'start_time' => '09:00',
            'end_time' => '13:00',
            'delivery_method' => 'remote',
            'effective_from' => '2026-12-01',
            'effective_to' => '',
        ], $overrides);
    }
}
