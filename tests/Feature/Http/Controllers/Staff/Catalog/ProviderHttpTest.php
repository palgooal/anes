<?php

namespace Tests\Feature\Http\Controllers\Staff\Catalog;

use App\AuditAction;
use App\Models\AuditLog;
use App\Models\ServiceEligibility;
use App\Models\ServiceProvider;
use App\Models\User;
use App\UserRole;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\CatalogTesting;
use Tests\TestCase;

/**
 * Provider profiles and eligibility over HTTP (B4), through ProviderManager.
 */
class ProviderHttpTest extends TestCase
{
    use CatalogTesting, LazilyRefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = $this->admin();
    }

    public function test_creating_a_profile_redirects_to_it_and_audits_once(): void
    {
        $account = User::factory()->role(UserRole::Fiqh)->create();

        $response = $this->actingAs($this->admin)->post(route('staff.providers.store'), [
            'user_id' => $account->id,
            'specialization' => "  فقه المريض \u{00A0}",
        ]);

        $profile = ServiceProvider::query()->sole();
        $response->assertRedirect(route('staff.providers.show', $profile))->assertSessionHasNoErrors()->assertSessionHas('status');
        $this->assertSame($account->id, $profile->user_id);
        $this->assertSame('فقه المريض', $profile->specialization);
        $this->assertSame(0, ServiceEligibility::query()->count());
        $this->assertSame([AuditAction::ProviderCreated], AuditLog::query()->pluck('action')->all());
    }

    /**
     * @return array<string, array{0: array<string, mixed>, 1: string, 2: string}>
     */
    public static function invalidProfileForms(): array
    {
        return [
            'no account' => [['user_id' => null], 'user_id', 'اختر الحساب.'],
            'account not a number' => [['user_id' => 'x'], 'user_id', 'اختر الحساب.'],
            'unknown account' => [['user_id' => 999999], 'user_id', 'الحساب غير موجود.'],
            'no specialization' => [['specialization' => ''], 'specialization', 'اكتب التخصص.'],
            'specialization of 2 characters' => [['specialization' => 'فق'], 'specialization', 'التخصص 3 أحرف على الأقل.'],
            'specialization of 151 characters' => [['specialization' => str_repeat('ف', 151)], 'specialization', 'التخصص 150 حرفًا على الأكثر.'],
        ];
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    #[DataProvider('invalidProfileForms')]
    public function test_invalid_profile_forms_write_nothing(array $overrides, string $field, string $message): void
    {
        $account = User::factory()->create();
        $before = $this->fullSnapshot();

        $this->actingAs($this->admin)->post(route('staff.providers.store'), array_merge(['user_id' => $account->id, 'specialization' => 'إرشاد ديني وروحي'], $overrides))
            ->assertSessionHasErrors([$field => $message]);

        $this->assertSame($before, $this->fullSnapshot());
    }

    /**
     * @return array<string, array{0: UserRole, 1: string, 2: string}>
     */
    public static function ineligibleAccounts(): array
    {
        return [
            'medical' => [UserRole::Medical, 'active', 'هذا الدور غير مؤهل لتقديم الخدمات حاليًا.'],
            'legal' => [UserRole::Legal, 'active', 'هذا الدور غير مؤهل لتقديم الخدمات حاليًا.'],
            'admin' => [UserRole::Admin, 'active', 'هذا الدور غير مؤهل لتقديم الخدمات حاليًا.'],
            'patient' => [UserRole::Patient, 'active', 'هذا الدور غير مؤهل لتقديم الخدمات حاليًا.'],
            'suspended guide' => [UserRole::Guide, 'suspended', 'لا يمكن إنشاء ملف لحساب غير نشط.'],
        ];
    }

    #[DataProvider('ineligibleAccounts')]
    public function test_ineligible_accounts_are_refused_by_the_business_layer(UserRole $role, string $status, string $message): void
    {
        $account = User::factory()->role($role)->create(['status' => $status]);
        $before = $this->fullSnapshot();

        $this->actingAs($this->admin)->post(route('staff.providers.store'), ['user_id' => $account->id, 'specialization' => 'إرشاد ديني وروحي'])
            ->assertSessionHasErrors(['user_id' => $message]);

        $this->assertSame($before, $this->fullSnapshot());
    }

    public function test_a_second_profile_for_the_same_account_is_refused(): void
    {
        $account = User::factory()->create();
        $this->actingAs($this->admin)->post(route('staff.providers.store'), ['user_id' => $account->id, 'specialization' => 'إرشاد ديني وروحي']);
        $before = $this->fullSnapshot();

        $this->actingAs($this->admin)->post(route('staff.providers.store'), ['user_id' => $account->id, 'specialization' => 'تخصص آخر'])
            ->assertSessionHasErrors(['user_id' => 'لهذا الحساب ملف مقدم خدمة.']);

        $this->assertSame($before, $this->fullSnapshot());
    }

    public function test_editing_changes_the_specialization_only(): void
    {
        $account = User::factory()->create();
        $other = User::factory()->create();
        $profile = $this->providers()->createProfile($this->admin, $account, 'إرشاد ديني وروحي');

        $this->actingAs($this->admin)->put(route('staff.providers.update', $profile), [
            'specialization' => 'فقه المريض',
            'user_id' => $other->id,
        ])->assertRedirect(route('staff.providers.show', $profile))->assertSessionHasNoErrors();

        $this->assertSame($account->id, $profile->fresh()->user_id);
        $this->assertSame('فقه المريض', $profile->fresh()->specialization);
        $this->assertSame(['specialization' => ['old' => 'إرشاد ديني وروحي', 'new' => 'فقه المريض']], AuditLog::query()->latest('id')->first()->changes);

        $before = $this->fullSnapshot();
        $this->actingAs($this->admin)->put(route('staff.providers.update', $profile), ['specialization' => 'فقه المريض'])
            ->assertSessionHas('status', 'لم يتغير التخصص.');
        $this->actingAs($this->admin)->put(route('staff.providers.update', $profile), ['specialization' => 'ف'])
            ->assertSessionHasErrors(['specialization' => 'التخصص 3 أحرف على الأقل.']);
        $this->assertSame($before, $this->fullSnapshot());
    }

    public function test_granting_and_revoking_from_either_page(): void
    {
        $service = $this->createService($this->admin);
        $profile = $this->providers()->createProfile($this->admin, User::factory()->create(), 'إرشاد ديني وروحي');
        $servicePage = route('staff.services.show', $service);
        $profilePage = route('staff.providers.show', $profile);

        $this->actingAs($this->admin)->from($servicePage)
            ->post(route('staff.eligibilities.store'), ['service_id' => $service->id, 'service_provider_id' => $profile->id])
            ->assertRedirect($servicePage)->assertSessionHasNoErrors();
        $this->assertFalse($service->fresh()->is_active, 'A service may be linked while inactive.');
        $this->assertSame(1, ServiceEligibility::query()->count());

        $this->actingAs($this->admin)->from($profilePage)
            ->post(route('staff.eligibilities.store'), ['service_id' => $service->id, 'service_provider_id' => $profile->id])
            ->assertRedirect($profilePage)->assertSessionHasErrors(['service_provider_id' => 'مقدم الخدمة مرتبط بهذه الخدمة.']);

        $this->actingAs($this->admin)->from($profilePage)
            ->delete(route('staff.eligibilities.destroy', [$service, $profile]), ['reason' => 'قصير'])
            ->assertSessionHasErrors(['reason' => 'السبب بين 10 و500 حرف.']);
        $this->actingAs($this->admin)->from($profilePage)
            ->delete(route('staff.eligibilities.destroy', [$service, $profile]), [])
            ->assertSessionHasErrors(['reason' => 'اكتب سبب الإزالة.']);
        $this->assertSame(1, ServiceEligibility::query()->count());

        $this->actingAs($this->admin)->from($profilePage)
            ->delete(route('staff.eligibilities.destroy', [$service, $profile]), ['reason' => 'إعادة تنظيم تشغيلية عامة.'])
            ->assertRedirect($profilePage)->assertSessionHasNoErrors();
        $this->assertSame(0, ServiceEligibility::query()->count());
        $this->assertModelExists($service);
        $this->assertModelExists($profile);

        $this->assertSame(
            [AuditAction::ServiceCreated, AuditAction::ProviderCreated, AuditAction::EligibilityGranted, AuditAction::EligibilityRevoked],
            AuditLog::query()->orderBy('id')->pluck('action')->all(),
        );
    }

    public function test_granting_to_a_provider_who_no_longer_qualifies_is_refused(): void
    {
        $service = $this->createService($this->admin);
        $profile = $this->providers()->createProfile($this->admin, User::factory()->create(), 'إرشاد ديني وروحي');
        DB::table('users')->where('id', $profile->user_id)->update(['status' => 'suspended']);
        $before = $this->fullSnapshot();

        $this->actingAs($this->admin)->post(route('staff.eligibilities.store'), ['service_id' => $service->id, 'service_provider_id' => $profile->id])
            ->assertSessionHasErrors(['service_provider_id' => 'حساب مقدم الخدمة غير نشط.']);

        $this->assertSame($before, $this->fullSnapshot());
    }

    public function test_an_existing_link_of_a_provider_who_no_longer_qualifies_can_be_removed(): void
    {
        $service = $this->createService($this->admin);
        $profile = $this->providers()->createProfile($this->admin, User::factory()->create(), 'إرشاد ديني وروحي');
        $this->providers()->grant($this->admin, $service, $profile);
        DB::table('users')->where('id', $profile->user_id)->update(['status' => 'suspended', 'role' => 'medical']);

        $this->actingAs($this->admin)->delete(route('staff.eligibilities.destroy', [$service, $profile]), ['reason' => 'الحساب لم يعد مؤهلًا.'])
            ->assertSessionHasNoErrors();

        $this->assertSame(0, ServiceEligibility::query()->count());
    }

    public function test_grant_validation_and_unknown_records(): void
    {
        $service = $this->createService($this->admin);
        $profile = $this->providers()->createProfile($this->admin, User::factory()->create(), 'إرشاد ديني وروحي');
        $before = $this->fullSnapshot();

        $this->actingAs($this->admin)->post(route('staff.eligibilities.store'), [])
            ->assertSessionHasErrors(['service_id' => 'اختر الخدمة.', 'service_provider_id' => 'اختر مقدم الخدمة.']);
        $this->actingAs($this->admin)->post(route('staff.eligibilities.store'), ['service_id' => 999999, 'service_provider_id' => $profile->id])
            ->assertSessionHasErrors(['service_id' => 'الخدمة غير موجودة.']);
        $this->actingAs($this->admin)->post(route('staff.eligibilities.store'), ['service_id' => $service->id, 'service_provider_id' => 999999])
            ->assertSessionHasErrors(['service_provider_id' => 'ملف مقدم الخدمة غير موجود.']);
        $this->actingAs($this->admin)->delete(route('staff.eligibilities.destroy', [$service, $profile]), ['reason' => 'سبب صالح لإزالة الرابط.'])
            ->assertSessionHasErrors(['service_provider_id' => 'مقدم الخدمة غير مرتبط بهذه الخدمة.']);

        $this->assertSame($before, $this->fullSnapshot());
    }

    public function test_the_read_pages_list_only_what_can_be_linked(): void
    {
        $service = $this->createService($this->admin);
        $linked = $this->providers()->createProfile($this->admin, User::factory()->create(['name' => 'مرتبط']), 'إرشاد');
        $free = $this->providers()->createProfile($this->admin, User::factory()->create(['name' => 'متاح']), 'إرشاد');
        $suspended = $this->providers()->createProfile($this->admin, User::factory()->create(['name' => 'موقوف']), 'إرشاد');
        $this->providers()->grant($this->admin, $service, $linked);
        DB::table('users')->where('id', $suspended->user_id)->update(['status' => 'suspended']);
        User::factory()->create(['name' => 'دون ملف']);
        User::factory()->role(UserRole::Medical)->create(['name' => 'طبي']);

        $this->actingAs($this->admin)->get(route('staff.services.show', $service))->assertOk()
            ->assertSee('data-linked="'.$linked->id.'"', false)
            ->assertSee('<option value="'.$free->id.'"', false)
            ->assertDontSee('<option value="'.$suspended->id.'"', false)
            ->assertDontSee('<option value="'.$linked->id.'"', false);

        $this->actingAs($this->admin)->get(route('staff.providers.create'))->assertOk()
            ->assertSee('دون ملف')->assertDontSee('طبي')->assertDontSee('مرتبط');

        $this->actingAs($this->admin)->get(route('staff.providers.index'))->assertOk()
            ->assertSee('غير مؤهل للإسناد');
    }

    public function test_creating_or_activating_an_account_creates_no_profile(): void
    {
        // SVC-BR-30, SVC-AC-19: a profile is only ever created explicitly.
        Notification::fake();
        $this->actingAs($this->admin)->post(route('staff.team.store'), [
            'name' => 'مرشد جديد',
            'role' => UserRole::Guide->value,
            'email' => 'new-guide@example.com',
            'phone' => '0577770001',
        ])->assertRedirect(route('staff.team'));

        $applicant = User::factory()->pending()->create(['password' => null]);
        $this->actingAs($this->admin)->from(route('staff.team'))->patch(route('staff.team.status', $applicant), ['status' => 'active'])
            ->assertRedirect(route('staff.team'));

        $this->assertSame(0, ServiceProvider::query()->count());
        $this->assertSame(0, AuditLog::query()->count());
    }
}
