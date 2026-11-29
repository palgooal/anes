<?php

namespace Tests\Feature\Http\Controllers\Staff\Catalog;

use App\Http\Controllers\Staff\Catalog\CatalogFailureMessages;
use App\Models\Service;
use App\Models\ServiceProvider;
use App\Models\User;
use App\Services\Catalog\CatalogLockUnavailable;
use App\UserRole;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\CatalogTesting;
use Tests\TestCase;

/**
 * B5: the administration screens of services and providers, the tab, the
 * corrected service name, and the removal of the in-browser services editor.
 */
class CatalogViewsTest extends TestCase
{
    use CatalogTesting, LazilyRefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = $this->admin();
    }

    // --- Tab, name and the old editor ---------------------------------------------------------

    public function test_the_tab_links_to_the_services_area_for_a_service_manager_only(): void
    {
        $this->actingAs($this->admin)->get(route('staff.team'))->assertOk()
            ->assertSee('href="'.route('staff.services.index').'"', false)
            ->assertSee('الخدمات ومقدمو الخدمة')
            ->assertDontSee('الخدمات والمحتوى');

        $html = $this->actingAs($this->admin)->get(route('staff.services.index'))->assertOk()->getContent();
        $tabs = substr($html, strpos($html, '<nav class="tabs"'), 3000);
        $this->assertMatchesRegularExpression('#<a href="'.preg_quote(route('staff.services.index'), '#').'"\s+class="on"\s+aria-current="page"\s*>\s*الخدمات ومقدمو الخدمة#u', $tabs);
    }

    public function test_the_dashboard_script_gets_the_services_url_only_with_the_permission(): void
    {
        $this->actingAs($this->admin)->get(route('staff.dashboard'))->assertOk()
            ->assertSee('"servicesUrl":'.json_encode(route('staff.services.index')), false);

        foreach ([UserRole::Guide, UserRole::Fiqh] as $role) {
            $this->actingAs(User::factory()->role($role)->create())->get(route('staff.dashboard'))->assertOk()
                ->assertSee('"servicesUrl":null', false);
        }
    }

    public function test_the_in_browser_services_editor_is_gone(): void
    {
        $script = file_get_contents(resource_path('js/dashboard.js'));

        foreach (['ACT.svsave', 'ACT.svadd', 'ACT.tysave', 'ACT.ctadd', 'var SVC=', "{k:'svc',l:'الخدمات والمحتوى'", 'data-a="svsave"', 'data-a="svadd"'] as $removed) {
            $this->assertStringNotContainsString($removed, $script);
        }

        $this->assertStringContainsString("APP.servicesUrl?{k:'svc',l:'الخدمات ومقدمو الخدمة',href:APP.servicesUrl", $script);
    }

    public function test_the_approved_service_name_is_shown(): void
    {
        foreach ([route('staff.services.index'), route('staff.dashboard'), route('staff.team')] as $url) {
            $this->actingAs($this->admin)->get($url)->assertOk()
                ->assertSee('خدمة الدعم والمساندة لمرضى الرعاية التلطيفية')
                ->assertDontSee('خدمة الدعم والمساندة في الرعاية التلطيفية');
        }
    }

    public function test_the_other_tabs_are_unchanged(): void
    {
        $page = $this->actingAs($this->admin)->get(route('staff.team'))->assertOk();

        foreach (['ov' => 'نظرة عامة', 'req' => 'الطلبات الواردة', 'bene' => 'المستفيدون', 'msgs' => 'الرسائل'] as $tab => $label) {
            $page->assertSee('href="'.route('staff.dashboard', ['tab' => $tab]).'"', false)->assertSee($label);
        }

        $page->assertSee('href="'.route('staff.team').'"', false)->assertSee('href="'.route('staff.whatsapp').'"', false);
        $page->assertSeeInOrder(['الطلبات الواردة', 'الفريق', 'المستفيدون', 'الخدمات ومقدمو الخدمة', 'الرسائل', 'إعدادات واتساب']);
    }

    // --- Service list ----------------------------------------------------------------------

    public function test_the_list_shows_status_duration_methods_order_and_counts(): void
    {
        $first = $this->createService($this->admin, ['name' => 'الأولى (تجريبي)', 'duration_minutes' => 60]);
        $second = $this->createService($this->admin, ['name' => 'الثانية (تجريبي)']);
        $this->manager()->activate($this->admin, $first);

        $page = $this->actingAs($this->admin)->get(route('staff.services.index'))->assertOk();

        $page->assertSeeInOrder(['الأولى (تجريبي)', 'مفعّلة', '٦٠ دقيقة', 'عن بُعد', 'الثانية (تجريبي)', 'موقوفة', '٤٥ دقيقة'])
            ->assertSee('الكل <b>٢</b>', false)->assertSee('المفعّلة <b>١</b>', false)->assertSee('الموقوفة <b>١</b>', false)
            ->assertSee('لا تعني أن الحجز عليها متاح الآن');

        // Moving: first cannot go up, last cannot go down.
        $html = $page->getContent();
        $this->assertMatchesRegularExpression('/name="direction" value="up">\s*<button[^>]*disabled[^>]*aria-label="انقل «الأولى \(تجريبي\)» إلى أعلى"/u', $html);
        $this->assertMatchesRegularExpression('/name="direction" value="down">\s*<button[^>]*disabled[^>]*aria-label="انقل «الثانية \(تجريبي\)» إلى أسفل"/u', $html);
        $this->assertSame(4, substr_count($html, 'action="'.route('staff.services.move', $first).'"') + substr_count($html, 'action="'.route('staff.services.move', $second).'"'));
    }

    public function test_moving_is_offered_on_the_full_list_only(): void
    {
        $service = $this->createService($this->admin);
        $this->manager()->activate($this->admin, $service);

        $this->actingAs($this->admin)->get(route('staff.services.index', ['status' => 'active']))->assertOk()
            ->assertSee($service->name)
            ->assertDontSee('action="'.route('staff.services.move', $service).'"', false);
    }

    public function test_empty_lists_have_an_empty_state(): void
    {
        $this->actingAs($this->admin)->get(route('staff.services.index'))->assertOk()
            ->assertSee('لا توجد خدمات بعد')->assertSee('href="'.route('staff.services.create').'"', false);
        $this->actingAs($this->admin)->get(route('staff.services.index', ['status' => 'active']))->assertOk()
            ->assertSee('لا توجد خدمات في هذه القائمة');
        $this->actingAs($this->admin)->get(route('staff.providers.index'))->assertOk()
            ->assertSee('لا توجد ملفات مقدمي خدمة بعد');
        $this->actingAs($this->admin)->get(route('staff.providers.create'))->assertOk()
            ->assertSee('لا توجد حسابات يمكن إنشاء ملف لها الآن')->assertSee('href="'.route('staff.team').'"', false);
    }

    // --- Service form ----------------------------------------------------------------------

    public function test_the_service_form_has_the_approved_fields_and_limits(): void
    {
        $page = $this->actingAs($this->admin)->get(route('staff.services.create'))->assertOk();

        $page->assertSee('action="'.route('staff.services.store').'"', false)
            ->assertSee('name="_token"', false)
            ->assertSee('id="name" name="name"', false)->assertSee('maxlength="150"', false)
            ->assertSee('id="description" name="description" maxlength="1000"', false)
            ->assertSee('min="15" max="240" step="5"', false)
            ->assertSee('<input type="hidden" name="supports_remote" value="0">', false)
            ->assertSee('<input type="hidden" name="supports_in_person" value="0">', false)
            ->assertSee('الجلسات الحضورية غير متاحة حتى اعتماد الجمعية')
            ->assertSee('لا تكتب هنا بيانات المرضى')
            ->assertDontSee('name="is_active"', false)->assertDontSee('name="sort_order"', false)->assertDontSee('name="name_key"', false);

        $this->assertMatchesRegularExpression('/name="supports_in_person" value="1"\s+disabled/', $page->getContent());
    }

    public function test_in_person_can_be_chosen_once_the_server_allows_it(): void
    {
        config(['services_catalog.in_person_enabled' => true]);

        $html = $this->actingAs($this->admin)->get(route('staff.services.create'))->assertOk()
            ->assertDontSee('الجلسات الحضورية غير متاحة حتى اعتماد الجمعية')->getContent();

        $this->assertDoesNotMatchRegularExpression('/name="supports_in_person" value="1"[^>]*disabled/', $html);
    }

    public function test_a_refused_form_shows_the_field_errors_and_keeps_the_input(): void
    {
        $this->actingAs($this->admin)->from(route('staff.services.create'))->followingRedirects()
            ->post(route('staff.services.store'), [
                'name' => 'اب',
                'description' => 'وصف مقبول للخدمة.',
                'duration_minutes' => '32',
                'supports_remote' => '1',
            ])
            ->assertOk()
            ->assertSee('اسم الخدمة 3 أحرف على الأقل.')
            ->assertSee('المدة بين 15 و240 دقيقة، بمضاعفات 5.')
            ->assertSee('value="اب"', false)
            ->assertSee('>وصف مقبول للخدمة.</textarea>', false)
            ->assertSee('value="32"', false)
            ->assertSee('aria-invalid="true"', false);

        $this->assertSame(0, Service::query()->count());
    }

    public function test_the_edit_form_is_filled_and_warns_that_changes_apply_to_later_bookings(): void
    {
        $service = $this->createService($this->admin, ['duration_minutes' => 60]);

        $this->actingAs($this->admin)->get(route('staff.services.edit', $service))->assertOk()
            ->assertSee('action="'.route('staff.services.update', $service).'"', false)
            ->assertSee('name="_method" value="PUT"', false)
            ->assertSee('value="'.$service->name.'"', false)
            ->assertSee('value="60"', false)
            ->assertSee('يسري على الحجوزات اللاحقة فقط');
    }

    // --- Service details -------------------------------------------------------------------

    public function test_an_inactive_service_offers_activation_with_a_confirmation(): void
    {
        $service = $this->createService($this->admin);

        $this->actingAs($this->admin)->get(route('staff.services.show', $service))->assertOk()
            ->assertSee('action="'.route('staff.services.activate', $service).'"', false)
            ->assertSee('data-confirm="تفعيل الخدمة', false)
            ->assertDontSee('action="'.route('staff.services.deactivate', $service).'"', false)
            ->assertSee('يجوز ربط مقدمي الخدمة بها قبل تفعيلها');
    }

    public function test_an_active_service_offers_deactivation_with_a_reason_and_a_confirmation(): void
    {
        $service = $this->createService($this->admin);
        $this->manager()->activate($this->admin, $service);

        $this->actingAs($this->admin)->get(route('staff.services.show', $service))->assertOk()
            ->assertSee('action="'.route('staff.services.deactivate', $service).'"', false)
            ->assertSee('data-confirm="إيقاف الخدمة', false)
            ->assertSee('id="deactivate-reason" name="reason" maxlength="500" required', false)
            ->assertSee('لا يعني أن الحجز عليها متاح الآن')
            ->assertDontSee('action="'.route('staff.services.activate', $service).'"', false);
    }

    public function test_a_refused_deactivation_shows_its_error_in_its_own_form(): void
    {
        $service = $this->createService($this->admin);
        $this->manager()->activate($this->admin, $service);
        $profile = $this->providers()->createProfile($this->admin, User::factory()->create(), 'إرشاد ديني وروحي');
        $this->providers()->grant($this->admin, $service, $profile);

        $html = $this->actingAs($this->admin)->from(route('staff.services.show', $service))->followingRedirects()
            ->post(route('staff.services.deactivate', $service), ['form' => 'deactivate', 'reason' => 'قصير'])
            ->assertOk()->assertSee('السبب بين 10 و500 حرف.')->getContent();

        $this->assertSame(1, substr_count($html, 'السبب بين 10 و500 حرف.'), 'Only the failed form shows the error.');
        $this->assertStringContainsString('>قصير</textarea>', $html);
        $this->assertTrue($service->fresh()->is_active);
    }

    public function test_a_refused_activation_is_shown(): void
    {
        $service = $this->createService($this->admin);
        DB::table('services')->where('id', $service->id)->update(['supports_in_person' => true]);

        $this->actingAs($this->admin)->from(route('staff.services.show', $service))->followingRedirects()
            ->post(route('staff.services.activate', $service), ['form' => 'activate'])
            ->assertOk()->assertSee('الجلسات الحضورية غير متاحة حتى اعتماد الجمعية.');
    }

    public function test_linked_providers_show_account_status_and_eligibility_separately(): void
    {
        $service = $this->createService($this->admin);
        $active = $this->providers()->createProfile($this->admin, User::factory()->create(['name' => 'مرشد مفعّل']), 'إرشاد');
        $suspended = $this->providers()->createProfile($this->admin, User::factory()->create(['name' => 'مرشد موقوف']), 'إرشاد');
        $this->providers()->grant($this->admin, $service, $active);
        $this->providers()->grant($this->admin, $service, $suspended);
        DB::table('users')->where('id', $suspended->user_id)->update(['status' => 'suspended']);

        $page = $this->actingAs($this->admin)->get(route('staff.services.show', $service))->assertOk();

        $page->assertSeeInOrder(['مرشد مفعّل', 'الحساب مفعّل', 'قابل للربط بخدمات'])
            ->assertSeeInOrder(['مرشد موقوف', 'الحساب موقوف', 'غير مؤهل للإسناد'])
            ->assertSee('لا يعني توفر موعد')
            ->assertSee('action="'.route('staff.eligibilities.destroy', [$service, $suspended]).'"', false)
            ->assertSee('data-confirm="إزالة مرشد موقوف', false);
    }

    public function test_the_grant_form_offers_only_linkable_profiles_or_explains_why_not(): void
    {
        $service = $this->createService($this->admin);

        $this->actingAs($this->admin)->get(route('staff.services.show', $service))->assertOk()
            ->assertSee('لا توجد ملفات مقدمي خدمة يمكن ربطها الآن')
            ->assertSee('href="'.route('staff.providers.create').'"', false)
            ->assertDontSee('id="grant-provider"', false);
    }

    // --- Provider pages --------------------------------------------------------------------

    public function test_the_provider_form_lists_only_eligible_accounts(): void
    {
        User::factory()->create(['name' => 'مرشد دون ملف']);
        User::factory()->role(UserRole::Fiqh)->create(['name' => 'فقيه دون ملف']);
        User::factory()->role(UserRole::Medical)->create(['name' => 'طبيب']);
        User::factory()->suspended()->create(['name' => 'مرشد موقوف']);

        $this->actingAs($this->admin)->get(route('staff.providers.create'))->assertOk()
            ->assertSee('action="'.route('staff.providers.store').'"', false)
            ->assertSee('مرشد دون ملف')->assertSee('فقيه دون ملف')
            ->assertDontSee('طبيب')->assertDontSee('مرشد موقوف')
            ->assertSee('id="specialization" name="specialization"', false)
            ->assertSee('لا تكتب هنا بيانات المرضى')
            ->assertSee('لا يُنشئ حسابًا جديدًا، ولا يمنح أهلية لأي خدمة');
    }

    public function test_a_suspended_providers_page_keeps_editing_and_removal_but_not_granting(): void
    {
        $service = $this->createService($this->admin);
        $profile = $this->providers()->createProfile($this->admin, User::factory()->create(), 'إرشاد ديني وروحي');
        $this->providers()->grant($this->admin, $service, $profile);
        DB::table('users')->where('id', $profile->user_id)->update(['status' => 'suspended']);

        $this->actingAs($this->admin)->get(route('staff.providers.show', $profile))->assertOk()
            ->assertSee('الحساب موقوف')->assertSee('غير مؤهل للإسناد')
            ->assertSee('الحساب غير مؤهل للإسناد الآن')
            ->assertSee('action="'.route('staff.providers.update', $profile).'"', false)
            ->assertSee('action="'.route('staff.eligibilities.destroy', [$service, $profile]).'"', false)
            ->assertDontSee('id="grant-service"', false);
    }

    public function test_an_eligible_providers_page_offers_inactive_services_too(): void
    {
        $inactive = $this->createService($this->admin, ['name' => 'خدمة موقوفة (تجريبي)']);
        $profile = $this->providers()->createProfile($this->admin, User::factory()->create(), 'إرشاد ديني وروحي');

        $this->actingAs($this->admin)->get(route('staff.providers.show', $profile))->assertOk()
            ->assertSee('id="grant-service"', false)
            ->assertSee('<option value="'.$inactive->id.'" >خدمة موقوفة (تجريبي) (موقوفة)</option>', false)
            ->assertSee('لا يعني توفر موعد أو إمكانية الحجز');
    }

    // --- Safety ----------------------------------------------------------------------------

    public function test_texts_are_escaped_on_every_screen(): void
    {
        $xss = '<script>alert(1)</script>';
        $service = $this->createService($this->admin, ['name' => 'خدمة '.$xss, 'description' => 'وصف '.$xss.' للاختبار']);
        $account = User::factory()->create(['name' => 'مرشد '.$xss]);
        $profile = $this->providers()->createProfile($this->admin, $account, 'تخصص '.$xss);
        $this->providers()->grant($this->admin, $service, $profile);

        foreach ([
            route('staff.services.index'),
            route('staff.services.show', $service),
            route('staff.services.edit', $service),
            route('staff.providers.index'),
            route('staff.providers.show', $profile),
        ] as $url) {
            $this->actingAs($this->admin)->get($url)->assertOk()
                ->assertDontSee($xss, false)
                ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false);
        }
    }

    public function test_no_screen_offers_deleting_a_service_or_a_profile(): void
    {
        $service = $this->createService($this->admin);
        $profile = $this->providers()->createProfile($this->admin, User::factory()->create(), 'إرشاد ديني وروحي');
        $this->providers()->grant($this->admin, $service, $profile);

        foreach ([
            route('staff.services.index'), route('staff.services.show', $service), route('staff.services.edit', $service),
            route('staff.providers.index'), route('staff.providers.show', $profile),
        ] as $url) {
            $html = $this->actingAs($this->admin)->get($url)->assertOk()->getContent();

            // The only DELETE forms are eligibility removals.
            preg_match_all('/<form[^>]*action="([^"]+)"[^>]*>(?:(?!<\/form>).)*name="_method" value="DELETE"/su', $html, $matches);
            foreach ($matches[1] as $action) {
                $this->assertSame(route('staff.eligibilities.destroy', [$service, $profile]), $action, $url);
            }

            $this->assertStringNotContainsString('حذف الخدمة', $html);
            $this->assertStringNotContainsString('حذف الملف', $html);
        }
    }

    public function test_a_missing_lock_row_still_stops_the_operation_in_the_business_layer(): void
    {
        DB::table('catalog_locks')->delete();

        try {
            $this->manager()->create($this->admin, $this->serviceData());
            $this->fail('A service was created without the catalog lock.');
        } catch (CatalogLockUnavailable) {
            $this->assertSame(0, Service::query()->count());
        }
    }

    public function test_a_missing_lock_row_shows_an_arabic_message_without_details(): void
    {
        DB::table('catalog_locks')->delete();
        config(['app.debug' => false]);

        $this->actingAs($this->admin)->from(route('staff.services.create'))->followingRedirects()
            ->post(route('staff.services.store'), $this->serviceData())
            ->assertOk()
            ->assertSee(CatalogFailureMessages::CATALOG_NOT_READY)
            ->assertDontSee('catalog_locks')
            ->assertDontSee('CatalogLockUnavailable');

        $this->assertSame(0, Service::query()->count());
        $this->assertSame(0, ServiceProvider::query()->count());
    }

    // --- Review of B5 (REV-B5-01, REV-B5-03) ---------------------------------------------------

    public function test_the_service_page_speaks_of_linked_not_eligible_providers(): void
    {
        $service = $this->createService($this->admin);
        $profile = $this->providers()->createProfile($this->admin, User::factory()->create(), 'إرشاد');
        $this->providers()->grant($this->admin, $service, $profile);
        DB::table('users')->where('id', $profile->user_id)->update(['status' => 'suspended']);

        $this->actingAs($this->admin)->get(route('staff.services.show', $service))->assertOk()
            ->assertSee('مقدمو الخدمة المرتبطون')
            ->assertSee('تفاصيل الخدمة ومقدمو الخدمة المرتبطون بها')
            ->assertSee('ومنها روابط حسابات موقوفة أو غير مؤهلة للإسناد')
            ->assertSee('غير مؤهل للإسناد')
            ->assertDontSee('المؤهلون');

        $this->actingAs($this->admin)->get(route('staff.providers.index'))->assertOk()
            ->assertSee('ولا يعني تحقق شروط الإسناد الفعلي ولا توفر موعد')
            ->assertDontSee('وأهليتهم');

        foreach ([route('staff.services.show', $service), route('staff.providers.index'), route('staff.providers.show', $profile)] as $url) {
            $this->actingAs($this->admin)->get($url)->assertOk()->assertDontSee('>مؤهل للإسناد<', false);
        }
    }

    public function test_the_dashboard_script_no_longer_describes_the_old_services_tab(): void
    {
        $script = file_get_contents(resource_path('js/dashboard.js'));

        foreach (['الخدمات والمحتوى', 'مسميات الخدمات', 'إضافة المحتوى'] as $old) {
            $this->assertStringNotContainsString($old, $script);
        }
        $this->assertStringContainsString('إدارة الخدمات ومقدمي الخدمة', $script);
    }

    public function test_the_staff_script_scrolls_only_the_tab_bar_to_the_active_tab(): void
    {
        $script = file_get_contents(resource_path('js/staff.js'));

        $this->assertStringContainsString("bar.querySelector('[aria-current=\"page\"]')", $script);
        $this->assertStringContainsString('bar.scrollLeft +=', $script);
        $this->assertStringNotContainsString('scrollIntoView', $script, 'The page itself must not scroll.');
    }

    public function test_a_refused_removal_on_the_service_page_stays_in_its_own_form(): void
    {
        $service = $this->createService($this->admin);
        $first = $this->providers()->createProfile($this->admin, User::factory()->create(['name' => 'مرشد أول']), 'إرشاد');
        $second = $this->providers()->createProfile($this->admin, User::factory()->create(['name' => 'مرشد ثان']), 'إرشاد');
        $this->providers()->grant($this->admin, $service, $first);
        $this->providers()->grant($this->admin, $service, $second);

        $html = $this->actingAs($this->admin)->from(route('staff.services.show', $service))->followingRedirects()
            ->delete(route('staff.eligibilities.destroy', [$service, $second]), ['form' => 'revoke-'.$second->id, 'reason' => 'سبب ثان'])
            ->assertOk()->getContent();

        $this->assertOnlyThisFormFailed($html, 'revoke-'.$second->id, ['revoke-'.$first->id], 'سبب ثان');
        $this->assertSame(2, $service->providers()->count(), 'Nothing was removed.');
    }

    public function test_a_refused_removal_on_the_provider_page_stays_in_its_own_form(): void
    {
        $first = $this->createService($this->admin, ['name' => 'خدمة أولى (تجريبي)']);
        $second = $this->createService($this->admin, ['name' => 'خدمة ثانية (تجريبي)']);
        $profile = $this->providers()->createProfile($this->admin, User::factory()->create(), 'إرشاد');
        $this->providers()->grant($this->admin, $first, $profile);
        $this->providers()->grant($this->admin, $second, $profile);

        $html = $this->actingAs($this->admin)->from(route('staff.providers.show', $profile))->followingRedirects()
            ->delete(route('staff.eligibilities.destroy', [$first, $profile]), ['form' => 'revoke-'.$first->id, 'reason' => 'سبب أول'])
            ->assertOk()->getContent();

        $this->assertOnlyThisFormFailed($html, 'revoke-'.$first->id, ['revoke-'.$second->id], 'سبب أول');
        $this->assertSame(2, $profile->services()->count(), 'Nothing was removed.');
    }

    public function test_the_form_field_only_chooses_where_errors_are_shown(): void
    {
        $service = $this->createService($this->admin);
        $this->manager()->activate($this->admin, $service);
        $profile = $this->providers()->createProfile($this->admin, User::factory()->create(), 'إرشاد');
        $this->providers()->grant($this->admin, $service, $profile);

        // A misleading "form" value does not stop a valid removal...
        $this->actingAs($this->admin)->delete(route('staff.eligibilities.destroy', [$service, $profile]), ['form' => 'grant', 'reason' => 'انتهت الحاجة إلى هذا الربط.'])
            ->assertRedirect();
        $this->assertSame(0, $service->providers()->count());

        // ...nor lets an invalid reason through: the refusal is only shown elsewhere.
        $this->actingAs($this->admin)->from(route('staff.services.show', $service))
            ->post(route('staff.services.deactivate', $service), ['form' => 'activate', 'reason' => 'قصير'])
            ->assertSessionHasErrors('reason');
        $this->assertTrue($service->fresh()->is_active);

        // ...nor grants permission.
        $guide = User::factory()->role(UserRole::Guide)->create();
        $this->actingAs($guide)->post(route('staff.services.deactivate', $service), ['form' => 'deactivate', 'reason' => 'سبب كاف للإيقاف.'])
            ->assertForbidden();
        $this->assertTrue($service->fresh()->is_active);

        $files = array_merge(...array_map(fn (string $dir): array => glob(app_path($dir.'/*.php')) ?: [], [
            'Http/Controllers/Staff/Catalog', 'Http/Requests/Staff/Catalog', 'Services/Catalog',
        ]));
        $this->assertGreaterThan(15, count($files));
        foreach ($files as $file) {
            $this->assertDoesNotMatchRegularExpression('#[\'"]form[\'"]#', file_get_contents($file), basename($file).' reads the "form" field.');
        }
    }

    /**
     * The failed form shows its error and the submitted reason; the other forms show neither.
     *
     * @param  list<string>  $others
     */
    private function assertOnlyThisFormFailed(string $html, string $failed, array $others, string $reason): void
    {
        $segment = fn (string $id): string => (string) preg_replace('#^.*?(<textarea id="'.$id.'".*?</form>).*$#su', '$1', $html, 1);

        $this->assertSame(1, substr_count($html, 'السبب بين 10 و500 حرف.'), 'The error is shown once.');
        $this->assertStringContainsString('السبب بين 10 و500 حرف.', $segment($failed));
        $this->assertMatchesRegularExpression('#aria-invalid="true"\s*>'.preg_quote($reason, '#').'</textarea>#u', $segment($failed));

        foreach ($others as $other) {
            $part = $segment($other);
            $this->assertStringNotContainsString('السبب بين 10 و500 حرف.', $part);
            $this->assertStringNotContainsString($reason, $part);
            $this->assertStringNotContainsString('aria-invalid', $part);
        }
    }

    public function test_a_provider_that_cannot_be_linked_has_a_grey_card_border_in_the_catalog_only(): void
    {
        // REV-B6-04: the card border keeps the role colour while the profile can be
        // linked, and turns grey when it cannot. The team page keeps the role colour.
        $service = $this->createService($this->admin);
        $active = $this->providers()->createProfile($this->admin, User::factory()->create(['name' => 'مرشد مفعّل']), 'إرشاد');
        $suspended = $this->providers()->createProfile($this->admin, User::factory()->create(['name' => 'مرشد موقوف']), 'إرشاد');
        $this->providers()->grant($this->admin, $service, $active);
        $this->providers()->grant($this->admin, $service, $suspended);
        DB::table('users')->where('id', $suspended->user_id)->update(['status' => 'suspended']);

        $border = fn (string $html, string $attribute, int $id): string => preg_match('#<article class="item" style="--c: ([^"]+)"[^>]*'.$attribute.'="'.$id.'"#', $html, $match) ? $match[1] : 'missing';

        foreach ([[route('staff.providers.index'), 'data-profile'], [route('staff.services.show', $service), 'data-linked']] as [$url, $attribute]) {
            $html = $this->actingAs($this->admin)->get($url)->assertOk()->getContent();
            $this->assertSame(UserRole::Guide->accentColor(), $border($html, $attribute, $active->id), $url);
            $this->assertSame('var(--line)', $border($html, $attribute, $suspended->id), $url);
        }

        $team = $this->actingAs($this->admin)->get(route('staff.team'))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('#<article class="item" style="--c: '.preg_quote(UserRole::Guide->accentColor(), '#').'" aria-labelledby="m'.$suspended->user_id.'"#', $team, 'The team page is unchanged.');
    }
}
