<?php

namespace Tests\Feature\Http\Controllers\Staff\Catalog;

use App\AuditAction;
use App\Models\AuditLog;
use App\Models\Service;
use App\Models\User;
use App\Services\Catalog\ServiceManager;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\CatalogTesting;
use Tests\TestCase;

/**
 * Service management over HTTP (B4): form requests, thin controllers calling
 * ServiceManager, redirects with Arabic messages, one audit entry per change.
 */
class ServiceHttpTest extends TestCase
{
    use CatalogTesting, LazilyRefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = $this->admin();
    }

    public function test_creating_a_service_redirects_to_it_and_audits_once(): void
    {
        $response = $this->actingAs($this->admin)->post(route('staff.services.store'), $this->form());

        $service = Service::query()->sole();
        $response->assertRedirect(route('staff.services.show', $service))->assertSessionHas('status')->assertSessionHasNoErrors();
        $this->assertFalse($service->is_active);
        $this->assertSame(1, $service->sort_order);
        $this->assertSame(1, AuditLog::query()->count());
        $this->assertSame(AuditAction::ServiceCreated, AuditLog::query()->sole()->action);
        $this->assertSame($this->admin->id, AuditLog::query()->sole()->actor_id);
    }

    public function test_unchecked_checkboxes_mean_not_allowed(): void
    {
        $form = $this->form();
        unset($form['supports_in_person']);

        $this->actingAs($this->admin)->post(route('staff.services.store'), $form)->assertSessionHasNoErrors();
        $this->assertFalse(Service::query()->sole()->supports_in_person);

        unset($form['supports_remote']);
        $form['name'] = 'خدمة دون طرق (تجريبي)';
        $this->actingAs($this->admin)->from(route('staff.services.create'))->post(route('staff.services.store'), $form)
            ->assertRedirect(route('staff.services.create'))
            ->assertSessionHasErrors(['supports_remote' => 'اختر طريقة تقديم واحدة على الأقل.']);
    }

    /**
     * @return array<string, array{0: array<string, mixed>, 1: string, 2: string}>
     */
    public static function invalidForms(): array
    {
        return [
            'name missing' => [['name' => ''], 'name', 'اكتب اسم الخدمة.'],
            'name of 2 characters' => [['name' => 'اب'], 'name', 'اسم الخدمة 3 أحرف على الأقل.'],
            'name of 2 characters after Unicode trimming' => [['name' => "\u{00A0}اب\u{200B}"], 'name', 'اسم الخدمة 3 أحرف على الأقل.'],
            'name of 151 characters' => [['name' => str_repeat('خ', 151)], 'name', 'اسم الخدمة 150 حرفًا على الأكثر.'],
            'description of 9 characters' => [['description' => str_repeat('و', 9)], 'description', 'وصف الخدمة 10 أحرف على الأقل.'],
            'description of 1001 characters' => [['description' => str_repeat('و', 1001)], 'description', 'وصف الخدمة 1000 حرف على الأكثر.'],
            'duration of 10' => [['duration_minutes' => 10], 'duration_minutes', 'المدة بين 15 و240 دقيقة، بمضاعفات 5.'],
            'duration of 245' => [['duration_minutes' => 245], 'duration_minutes', 'المدة بين 15 و240 دقيقة، بمضاعفات 5.'],
            'duration of 32' => [['duration_minutes' => 32], 'duration_minutes', 'المدة بين 15 و240 دقيقة، بمضاعفات 5.'],
            'duration as text' => [['duration_minutes' => 'ساعة'], 'duration_minutes', 'المدة بين 15 و240 دقيقة، بمضاعفات 5.'],
            'in person while disabled' => [['supports_in_person' => '1'], 'supports_in_person', 'الجلسات الحضورية غير متاحة حتى اعتماد الجمعية.'],
            'no delivery method' => [['supports_remote' => '0', 'supports_in_person' => '0'], 'supports_remote', 'اختر طريقة تقديم واحدة على الأقل.'],
            'remote not a boolean' => [['supports_remote' => 'نعم'], 'supports_remote', 'حدد طرق التقديم.'],
        ];
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    #[DataProvider('invalidForms')]
    public function test_invalid_forms_return_arabic_errors_and_write_nothing(array $overrides, string $field, string $message): void
    {
        $existing = $this->createService($this->admin, ['name' => 'خدمة قائمة (تجريبي)']);
        $before = $this->catalogSnapshot();

        $this->actingAs($this->admin)->from(route('staff.services.create'))
            ->post(route('staff.services.store'), $this->form($overrides))
            ->assertRedirect(route('staff.services.create'))
            ->assertSessionHasErrors([$field => $message]);
        $this->actingAs($this->admin)->from(route('staff.services.edit', $existing))
            ->put(route('staff.services.update', $existing), $this->form($overrides))
            ->assertRedirect(route('staff.services.edit', $existing))
            ->assertSessionHasErrors([$field => $message]);

        $this->assertSame($before, $this->catalogSnapshot());
    }

    public function test_a_name_equal_after_normalisation_is_refused_without_database_details(): void
    {
        $this->createService($this->admin, ['name' => 'Spiritual Support']);
        $other = $this->createService($this->admin, ['name' => 'خدمة أخرى (تجريبي)']);
        $before = $this->catalogSnapshot();

        foreach ([
            fn () => $this->post(route('staff.services.store'), $this->form(['name' => "  spiritual \u{00A0} SUPPORT "])),
            fn () => $this->put(route('staff.services.update', $other), $this->form(['name' => 'SPIRITUAL SUPPORT'])),
        ] as $request) {
            $this->actingAs($this->admin);
            $response = $request();

            $response->assertSessionHasErrors(['name' => 'يوجد خدمة بهذا الاسم.']);
            $errors = implode(' ', session('errors')->all());
            $this->assertStringNotContainsString('SQL', $errors);
            $this->assertStringNotContainsString('name_key', $errors);
        }

        $this->assertSame($before, $this->catalogSnapshot());
    }

    public function test_a_service_keeps_its_own_name_when_edited(): void
    {
        $service = $this->createService($this->admin, ['name' => 'spiritual support']);

        $this->actingAs($this->admin)->put(route('staff.services.update', $service), $this->form(['name' => 'Spiritual Support']))
            ->assertRedirect(route('staff.services.show', $service))->assertSessionHasNoErrors();

        $this->assertSame('Spiritual Support', $service->fresh()->name);
    }

    public function test_operational_fields_in_the_request_are_ignored(): void
    {
        $this->actingAs($this->admin)->post(route('staff.services.store'), $this->form([
            'is_active' => '1',
            'sort_order' => 50,
            'name_key' => str_repeat('0', 64),
            'actor_id' => 999,
            'id' => 77,
        ]))->assertSessionHasNoErrors();

        $service = Service::query()->sole();
        $this->assertFalse($service->is_active);
        $this->assertSame(1, $service->sort_order);
        $this->assertSame(Service::nameKey('خدمة الدعم الروحي (تجريبي)'), $service->name_key);
        $this->assertNotSame(77, $service->id);
        $this->assertSame($this->admin->id, AuditLog::query()->sole()->actor_id);

        $this->actingAs($this->admin)->put(route('staff.services.update', $service), $this->form([
            'duration_minutes' => 60,
            'is_active' => '1',
            'sort_order' => 9,
        ]))->assertSessionHasNoErrors();

        $this->assertFalse($service->fresh()->is_active);
        $this->assertSame(1, $service->fresh()->sort_order);
        $this->assertSame(['duration_minutes'], array_keys(AuditLog::query()->latest('id')->first()->changes));
    }

    public function test_an_unchanged_edit_records_nothing(): void
    {
        $service = $this->createService($this->admin);
        $before = $this->catalogSnapshot();

        $this->actingAs($this->admin)->put(route('staff.services.update', $service), $this->form())
            ->assertSessionHas('status', 'لم تتغير بيانات الخدمة.');

        $this->assertSame($before, $this->catalogSnapshot());
    }

    public function test_activating_and_deactivating_through_http(): void
    {
        $service = $this->createService($this->admin);
        $show = route('staff.services.show', $service);

        $this->actingAs($this->admin)->from($show)->post(route('staff.services.activate', $service))->assertRedirect($show)->assertSessionHas('status');
        $this->assertTrue($service->fresh()->is_active);

        $this->actingAs($this->admin)->from($show)->post(route('staff.services.activate', $service))
            ->assertRedirect($show)->assertSessionHasErrors(['catalog' => 'الخدمة مفعّلة مسبقًا.']);

        $this->actingAs($this->admin)->from($show)->post(route('staff.services.deactivate', $service), ['reason' => 'قصير'])
            ->assertSessionHasErrors(['reason' => 'السبب بين 10 و500 حرف.']);
        $this->actingAs($this->admin)->from($show)->post(route('staff.services.deactivate', $service), [])
            ->assertSessionHasErrors(['reason' => 'اكتب سبب الإيقاف.']);
        $this->assertTrue($service->fresh()->is_active);

        $this->actingAs($this->admin)->from($show)->post(route('staff.services.deactivate', $service), ['reason' => '  مراجعة تشغيلية عامة للخدمة.  '])
            ->assertRedirect($show)->assertSessionHasNoErrors();
        $this->assertFalse($service->fresh()->is_active);
        $this->assertSame('مراجعة تشغيلية عامة للخدمة.', AuditLog::query()->latest('id')->first()->reason);

        $this->assertSame(
            [AuditAction::ServiceCreated, AuditAction::ServiceActivated, AuditAction::ServiceDeactivated],
            AuditLog::query()->orderBy('id')->pluck('action')->all(),
        );
    }

    public function test_a_service_stored_with_in_person_cannot_be_activated_while_it_is_disabled(): void
    {
        $service = $this->createService($this->admin);
        DB::table('services')->where('id', $service->id)->update(['supports_in_person' => true]);
        $before = $this->catalogSnapshot();

        $this->actingAs($this->admin)->post(route('staff.services.activate', $service))
            ->assertSessionHasErrors(['supports_in_person' => 'الجلسات الحضورية غير متاحة حتى اعتماد الجمعية.']);

        $this->assertSame($before, $this->catalogSnapshot());
    }

    public function test_moving_through_http(): void
    {
        $first = $this->createService($this->admin, ['name' => 'الأولى (تجريبي)']);
        $second = $this->createService($this->admin, ['name' => 'الثانية (تجريبي)']);

        $this->actingAs($this->admin)->post(route('staff.services.move', $second), ['direction' => 'up'])
            ->assertRedirect(route('staff.services.index'))->assertSessionHasNoErrors();
        $this->assertSame([$second->id, $first->id], Service::query()->ordered()->pluck('id')->all());

        $before = $this->catalogSnapshot();
        $this->actingAs($this->admin)->post(route('staff.services.move', $second), ['direction' => 'up'])
            ->assertSessionHasErrors(['direction' => 'الخدمة في أعلى القائمة.']);
        $this->actingAs($this->admin)->post(route('staff.services.move', $second), ['direction' => 'sideways'])
            ->assertSessionHasErrors(['direction' => 'اتجاه النقل غير صحيح.']);
        $this->actingAs($this->admin)->post(route('staff.services.move', $second), [])
            ->assertSessionHasErrors('direction');
        $this->assertSame($before, $this->catalogSnapshot());
    }

    public function test_the_list_filters_by_status_and_escapes_names(): void
    {
        $active = $this->createService($this->admin, ['name' => '<b>خدمة مفعّلة</b>']);
        $this->createService($this->admin, ['name' => 'خدمة موقوفة (تجريبي)']);
        $this->manager()->activate($this->admin, $active);

        $this->actingAs($this->admin)->get(route('staff.services.index', ['status' => 'active']))
            ->assertOk()
            ->assertSee('&lt;b&gt;خدمة مفعّلة&lt;/b&gt;', false)
            ->assertDontSee('<b>خدمة مفعّلة</b>', false)
            ->assertDontSee('خدمة موقوفة (تجريبي)');

        $this->actingAs($this->admin)->get(route('staff.services.index', ['status' => 'inactive']))
            ->assertOk()->assertSee('خدمة موقوفة (تجريبي)')->assertDontSee('خدمة مفعّلة');

        $this->actingAs($this->admin)->get(route('staff.services.index', ['status' => 'anything']))
            ->assertOk()->assertSee('خدمة موقوفة (تجريبي)')->assertSee('خدمة مفعّلة');
    }

    public function test_an_admin_who_lost_the_permission_mid_request_is_refused_by_the_business_layer(): void
    {
        $service = $this->createService($this->admin);
        $before = $this->catalogSnapshot();

        // The middleware has already let the request through when the controller asks
        // for ServiceManager; the account is suspended at that moment.
        $this->app->resolving(ServiceManager::class, function () {
            DB::table('users')->where('id', $this->admin->id)->update(['status' => 'suspended']);
        });

        $this->actingAs($this->admin)->post(route('staff.services.activate', $service))
            ->assertSessionHasErrors(['catalog' => 'لم تعد لديك صلاحية إدارة الخدمات.']);

        $this->assertSame($before, $this->catalogSnapshot());
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function form(array $overrides = []): array
    {
        return array_merge([
            'name' => 'خدمة الدعم الروحي (تجريبي)',
            'description' => 'جلسة فردية عن بعد مع مرشد ديني وروحي.',
            'duration_minutes' => '45',
            'supports_remote' => '1',
            'supports_in_person' => '0',
        ], $overrides);
    }
}
