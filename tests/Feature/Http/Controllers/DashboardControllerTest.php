<?php

namespace Tests\Feature\Http\Controllers;

use App\AccountStatus;
use App\Models\Booking;
use App\Models\Service;
use App\Models\ServiceProvider;
use App\Models\User;
use App\Services\Availability\AvailabilityService;
use App\Services\Booking\BookingAdmin;
use App\Services\Booking\BookingService;
use App\UserRole;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * SEC-02A: the first page of every role shows real data, its own data, and nothing else.
 */
class DashboardControllerTest extends TestCase
{
    use LazilyRefreshDatabase;

    /** Every beneficiary field, as values no page of a provider or beneficiary may carry. */
    private const PERSONAL = ['name' => 'اسم-المستفيد-السري', 'email' => 'private-beneficiary@example.test', 'phone' => '966559998887',
        'city' => 'مدينة-سرية', 'hospital' => 'مستشفى-سري', 'age' => 93];

    private ?Service $service = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-12-06 06:00:00', 'UTC'));
        Http::preventStrayRequests();
        Notification::fake();
    }

    private function provider(UserRole $role = UserRole::Guide): ServiceProvider
    {
        $provider = ServiceProvider::factory()->create(['user_id' => User::factory()->role($role)->create()->id]);
        $this->service ??= Service::factory()->active()->create(['name' => 'خدمة فعلية', 'duration_minutes' => 60]);
        $this->service->providers()->attach($provider);

        return $provider;
    }

    private function booking(ServiceProvider $provider, string $reference, array $extra = [], string $start = '2026-12-07 07:00:00'): Booking
    {
        $start = CarbonImmutable::parse($start, 'UTC');

        return Booking::factory()->create($extra + self::PERSONAL + [
            'service_id' => $this->service->id, 'reserved_provider_id' => $provider->id, 'status' => 'confirmed', 'reference' => $reference,
            'starts_at' => $start, 'ends_at' => $start->addHour(), 'duration_minutes' => 60, 'confirmed_at' => now()->subDays(3), 'assigned_at' => now()->subDay(),
        ]);
    }

    private function page(User $user): TestResponse
    {
        return $this->actingAs($user)->get(route($user->role->isBeneficiary() ? 'portal' : 'staff.dashboard'))->assertOk();
    }

    private function kpi(TestResponse $page, string $key): ?int
    {
        preg_match('/data-kpi="'.preg_quote($key, '/').'"><b>([٠-٩]+)<\/b>/u', $page->getContent(), $match);

        return isset($match[1]) ? (int) strtr($match[1], array_combine(['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'], range(0, 9))) : null;
    }

    // --- Access and layout ------------------------------------------------------------------------

    public function test_guest_is_sent_to_the_matching_login_screen(): void
    {
        $this->get(route('portal'))->assertRedirect(route('login'));
        $this->get(route('staff.dashboard'))->assertRedirect(route('staff.login'));
        $this->get(route('dashboard'))->assertRedirect(route('login'));
    }

    public function test_dashboard_link_redirects_each_user_to_their_own_page(): void
    {
        $this->actingAs(User::factory()->patient()->create())->get(route('dashboard'))->assertRedirect(route('portal'));
        $this->actingAs(User::factory()->create())->get(route('dashboard'))->assertRedirect(route('staff.dashboard'));
        $this->actingAs(User::factory()->create())->get(route('portal'))->assertRedirect(route('staff.dashboard'));
        $this->actingAs(User::factory()->patient()->create())->get(route('staff.dashboard'))->assertRedirect(route('portal'));
    }

    public function test_every_role_sees_its_name_role_and_a_working_sign_out(): void
    {
        foreach (UserRole::cases() as $role) {
            $page = $this->page(User::factory()->role($role)->create(['name' => 'سالم أحمد', 'status' => AccountStatus::Active]));
            $page->assertSee('سالم أحمد · '.$role->label())->assertSee('action="'.route('logout').'"', false)->assertSee('خروج');
        }
        $this->post(route('logout'))->assertRedirect();
        $this->assertGuest();
    }

    /** Words of the removed prototype: forms, invented people, and actions that claimed to succeed. */
    public function test_no_role_sees_a_prototype_form_invented_data_or_a_false_success(): void
    {
        foreach (UserRole::cases() as $role) {
            $html = $this->page(User::factory()->role($role)->create(['name' => 'سالم']))->getContent();
            foreach (['نموذج تجريبي', 'السبيعي', 'الشهري', 'القحطاني', 'مرضاي', 'مقاييسي', 'متابعتي', 'ختمتي', 'الرسائل', 'الطلبات الواردة', 'وثّق الجلسة',
                'غيّر كلمة المرور', 'ابدأ الجلسة', 'انضم إلى الجلسة', 'أسئلتي', 'data-a=', 'app-config', '<textarea', 'type="password"'] as $removed) {
                $this->assertStringNotContainsString($removed, $html, $role->value.': '.$removed);
            }
            // The only forms are signing out, here and on every device (DEC-AUTH-004).
            $this->assertSame(2, substr_count($html, '<form'), $role->value);
            $this->assertStringNotContainsString('dashboard.js', $html);
        }
    }

    public function test_only_whoever_holds_manage_whatsapp_gets_the_whatsapp_settings_link(): void
    {
        $this->page($admin = User::factory()->admin()->create())->assertSee('href="'.route('staff.whatsapp').'"', false);
        $this->actingAs($admin)->get(route('staff.whatsapp'))->assertOk();

        foreach ([UserRole::Guide, UserRole::Fiqh, UserRole::Medical, UserRole::Legal, UserRole::Patient, UserRole::Companion] as $role) {
            $this->page(User::factory()->role($role)->create())->assertDontSee('/staff/settings/whatsapp', false);
        }
    }

    public function test_beneficiaries_get_the_service_whatsapp_number(): void
    {
        view()->share('waNumber', '966500000000');
        $this->page(User::factory()->patient()->create())->assertSee('https://wa.me/966500000000', false);
    }

    // --- Administrator ---------------------------------------------------------------------------

    public function test_the_administrator_sees_real_totals(): void
    {
        $provider = $this->provider();
        $this->booking($provider, 'ANS-AAAAAAAA');
        $this->booking($provider, 'ANS-BBBBBBBB', ['assigned_at' => null], '2026-12-08 07:00:00');
        $this->booking($provider, 'ANS-CCCCCCCC', [], '2026-12-06 09:00:00');
        $this->booking($provider, 'ANS-DDDDDDDD', [], '2026-12-06 04:00:00');                         // today, ended
        $this->booking($provider, 'ANS-EEEEEEEE', [], '2026-12-06 21:30:00');                         // tomorrow in Riyadh
        $this->booking($provider, 'ANS-FFFFFFFF', ['status' => 'cancelled']);
        $this->booking($provider, 'ANS-GGGGGGGG', ['status' => 'held', 'reference' => null, 'assigned_at' => null]);
        $lost = $this->provider();
        $this->booking($lost, 'ANS-HHHHHHHH', [], '2026-12-09 07:00:00');
        $lost->user->forceFill(['status' => AccountStatus::Suspended])->save();
        User::factory()->pending()->count(2)->create();

        $page = $this->page(User::factory()->admin()->create());
        $this->assertSame([5, 2, 1, 1], array_map(fn ($key) => $this->kpi($page, "real-{$key}"), ['upcoming', 'today', 'assign', 'attention']));
        $this->assertSame([1, 0, 0, 0, 1, 2], array_map(fn ($key) => $this->kpi($page, "team-{$key}"), ['guide', 'fiqh', 'medical', 'legal', 'admin', 'pending']));
        $this->assertNull($this->kpi($page, 'demo-upcoming'));
        foreach (self::PERSONAL as $value) {
            is_string($value) && $page->assertDontSee($value);
        }
    }

    public function test_the_administrators_empty_state_is_zeros_not_invented_numbers(): void
    {
        $page = $this->page(User::factory()->admin()->create());
        foreach (['real-upcoming', 'real-today', 'real-assign', 'real-attention', 'team-guide', 'team-pending'] as $key) {
            $this->assertSame(0, $this->kpi($page, $key), $key);
        }
    }

    public function test_the_totals_match_the_bookings_page_they_lead_to(): void
    {
        $provider = $this->provider();
        $this->booking($provider, 'ANS-AAAAAAAA', ['assigned_at' => null]);
        $this->service->forceFill(['is_active' => false])->save();
        $admin = User::factory()->admin()->create();
        $page = $this->page($admin);
        $counts = $this->actingAs($admin)->get(route('staff.bookings.index'))->viewData('counts');
        $this->assertSame([$counts['assign'], $counts['attention']], [$this->kpi($page, 'real-assign'), $this->kpi($page, 'real-attention')]);
        $this->assertSame(['assign' => 1, 'attention' => 1, 'link' => 1], $counts);
    }

    // --- Guide and fiqh consultant ------------------------------------------------------------------

    /** @return array<string, array{0: UserRole}> */
    public static function providers(): array
    {
        return ['guide' => [UserRole::Guide], 'fiqh' => [UserRole::Fiqh]];
    }

    #[DataProvider('providers')]
    public function test_a_provider_sees_their_assigned_bookings_without_any_beneficiary_field(UserRole $role): void
    {
        $provider = $this->provider($role);
        $this->booking($provider, 'ANS-AAAAAAAA');
        $this->booking($provider, 'ANS-BBBBBBBB', ['status' => 'completed'], '2026-12-01 07:00:00');
        $this->booking($provider, 'ANS-CCCCCCCC', ['status' => 'no_show'], '2026-12-02 07:00:00');
        $this->booking($provider, 'ANS-DDDDDDDD', [], '2026-12-06 05:30:00');                          // in progress
        $this->booking($provider, 'ANS-EEEEEEEE', [], '2026-12-05 07:00:00');                          // ended, not recorded
        $this->booking($provider, 'ANS-FFFFFFFF', ['status' => 'completed'], '2026-12-06 05:15:00');   // recorded before its planned end

        $page = $this->page($provider->user);
        $page->assertSee('خدمة فعلية')->assertSee('2026-12-07 10:00')->assertSeeInOrder(['المواعيد القادمة', 'ANS-DDDDDDDD', 'ANS-AAAAAAAA', 'المواعيد السابقة', 'ANS-FFFFFFFF', 'ANS-EEEEEEEE', 'ANS-CCCCCCCC', 'ANS-BBBBBBBB'])
            ->assertSee('انتهى الموعد')->assertSee(route('staff.sessions.show', 'ANS-EEEEEEEE'))->assertSee(route('staff.sessions.show', 'ANS-DDDDDDDD'))
            ->assertDontSee(route('staff.sessions.show', 'ANS-AAAAAAAA'))->assertSee('اكتملت الجلسة')->assertSee('لم يحضر');
        // Only the ended session says so; the one in progress keeps its confirmed status.
        $this->assertSame(1, substr_count($page->getContent(), 'انتهى الموعد'));
        $this->assertSame([2, 1, 2], array_map(fn ($key) => $this->kpi($page, "real-{$key}"), ['upcomingCount', 'todayCount', 'completedCount']));

        foreach (self::PERSONAL as $field => $value) {
            is_string($value) && $page->assertDontSee($value);
            foreach (['upcoming', 'past'] as $list) {
                foreach ($page->viewData('kinds')['real'][$list] as $booking) {
                    $this->assertArrayNotHasKey($field, $booking->getAttributes(), 'Beneficiary data is not even read.');
                }
            }
        }
    }

    public function test_the_beneficiary_columns_are_never_selected_for_a_provider(): void
    {
        $provider = $this->provider();
        $this->booking($provider, 'ANS-AAAAAAAA');
        $queries = [];
        DB::listen(function ($query) use (&$queries) {
            $queries[] = $query->sql;
        });
        $this->page($provider->user);
        $lists = array_filter($queries, fn ($sql) => preg_match('/from ["`]bookings["`]/', $sql) === 1 && ! str_contains($sql, 'count('));
        $this->assertNotEmpty($lists);
        foreach ($lists as $sql) {
            $this->assertStringStartsNotWith('select *', $sql);
            $this->assertSame(0, preg_match('/["`](?:name|email|phone|city|hospital|age|gender)["`][^"`]*from ["`]bookings/', $sql), $sql);
        }
    }

    public function test_reserved_capacity_that_was_never_assigned_is_not_shown(): void
    {
        $provider = $this->provider();
        $this->booking($provider, 'ANS-AAAAAAAA', ['assigned_at' => null]);
        $this->booking($provider, 'ANS-BBBBBBBB', ['assigned_at' => null, 'status' => 'completed'], '2026-12-01 07:00:00');
        $this->booking($provider, 'ANS-CCCCCCCC', ['status' => 'held']);
        $this->booking($provider, 'ANS-DDDDDDDD', ['status' => 'expired']);
        $this->booking($provider, 'ANS-EEEEEEEE', ['status' => 'cancelled']);

        $page = $this->page($provider->user)->assertDontSee('ANS-')->assertSee('لا توجد مواعيد مسندة إليك.')->assertSee('لا توجد مواعيد سابقة.');
        $this->assertSame([0, 0, 0], array_map(fn ($key) => $this->kpi($page, "real-{$key}"), ['upcomingCount', 'todayCount', 'completedCount']));
    }

    public function test_assigning_moving_rescheduling_and_cancelling_change_what_each_provider_sees(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-01 06:00:00', 'UTC'));
        $admin = User::factory()->admin()->create();
        [$first, $second] = [$this->provider(), $this->provider(UserRole::Fiqh)];
        foreach ([$first, $second] as $provider) {
            app(AvailabilityService::class)->createRule($admin, $provider, ['weekday' => 1, 'start_time' => '09:00', 'end_time' => '16:00', 'delivery_method' => 'remote', 'effective_from' => '2026-12-01']);
        }
        $booking = $this->booking($first, 'ANS-AAAAAAAA', ['assigned_at' => null]);
        $sees = fn (ServiceProvider $provider): bool => str_contains($this->page($provider->user)->getContent(), 'ANS-AAAAAAAA');
        $engine = app(BookingAdmin::class);

        $this->assertSame([false, false], [$sees($first), $sees($second)]);
        $engine->assign($admin, $booking->id, $first->id);
        $this->assertSame([true, false], [$sees($first), $sees($second)]);
        $engine->assign($admin, $booking->id, $second->id);
        $this->assertSame([false, true], [$sees($first), $sees($second)]);
        $engine->reschedule($admin, $booking->id, CarbonImmutable::parse('2026-12-07 09:00', 'UTC'));
        $this->assertSame([false, false], [$sees($first), $sees($second)], 'Rescheduling drops the assignment.');
        $engine->assign($admin, $booking->id, $first->id);
        $engine->cancel($admin, $booking->id, 'طلب المستفيد عبر واتساب');
        $this->assertSame([false, false], [$sees($first), $sees($second)]);
    }

    public function test_a_provider_never_sees_another_providers_bookings_and_a_profile_of_another_role_shows_none(): void
    {
        [$first, $second] = [$this->provider(), $this->provider()];
        $this->booking($second, 'ANS-AAAAAAAA');
        $this->page($first->user)->assertDontSee('ANS-AAAAAAAA');

        // The account keeps its profile, but its role no longer provides services.
        $second->user->forceFill(['role' => UserRole::Medical])->save();
        $this->page($second->user->fresh())->assertDontSee('ANS-AAAAAAAA')->assertSee('لا توجد مهام متاحة لحسابك حاليًا.');
        // An active guide without a profile holds nothing.
        $this->page(User::factory()->create())->assertSee('لا توجد مواعيد مسندة إليك.')->assertDontSee('توافري');
    }

    public function test_medical_and_legal_accounts_enter_and_are_told_nothing_is_available(): void
    {
        $this->booking($this->provider(), 'ANS-AAAAAAAA');
        foreach ([UserRole::Medical, UserRole::Legal] as $role) {
            $this->page(User::factory()->role($role)->create())->assertSee('لا توجد مهام متاحة لحسابك حاليًا.')
                ->assertDontSee('ANS-')->assertDontSee('data-kpi', false)->assertDontSee('توافري')->assertDontSee(route('staff.team'));
        }
    }

    // --- Patient and companion ------------------------------------------------------------------------

    public function test_a_beneficiary_sees_only_bookings_they_proved_never_by_phone_alone(): void
    {
        $provider = $this->provider();
        $owner = User::factory()->patient()->create(['phone' => self::PERSONAL['phone']]);
        $this->booking($provider, 'ANS-AAAAAAAA');
        $this->booking($provider, 'ANS-BBBBBBBB', [], '2026-12-08 07:00:00');
        $this->page($owner)->assertDontSee('ANS-')->assertSee('لا توجد حجوزات في قائمتك بعد.');

        $this->assertTrue(app(BookingService::class)->claim($owner, 'ANS-AAAAAAAA'));
        $this->page($owner)->assertSee('ANS-AAAAAAAA')->assertSee('2026-12-07 10:00')->assertDontSee('ANS-BBBBBBBB')
            ->assertDontSee(self::PERSONAL['name'])->assertDontSee(self::PERSONAL['hospital'])->assertDontSee($provider->user->phone);
        $this->page(User::factory()->patient()->create())->assertDontSee('ANS-');
    }

    public function test_a_beneficiary_without_upcoming_bookings_sees_an_empty_state(): void
    {
        $owner = User::factory()->patient()->create();
        $provider = $this->provider();
        foreach (['completed', 'no_show', 'cancelled'] as $i => $status) {
            $this->booking($provider, 'ANS-'.str_repeat('ABC'[$i], 8), ['status' => $status, 'user_id' => $owner->id]);
        }
        $this->booking($provider, 'ANS-DDDDDDDD', ['user_id' => $owner->id], '2026-12-05 07:00:00');
        $this->page($owner)->assertDontSee('ANS-')->assertSee('لا توجد مواعيد قادمة.');
    }

    public function test_a_companion_receives_nothing_of_the_patient(): void
    {
        $patient = User::factory()->patient()->create(['name' => 'المريض السري', 'phone' => '966551112223']);
        $companion = User::factory()->companion($patient)->create(['name' => 'المرافقة منى', 'phone' => '966551112224']);
        $provider = $this->provider();
        $this->booking($provider, 'ANS-AAAAAAAA', ['phone' => '966551112223', 'user_id' => $patient->id]);
        $own = $this->booking($provider, 'ANS-BBBBBBBB', ['phone' => '966551112224'], '2026-12-08 07:00:00');

        $queries = [];
        DB::listen(function ($query) use (&$queries) {
            $queries[] = [$query->sql, $query->bindings];
        });
        $page = $this->page($companion)->assertSee('المرافقة منى')->assertDontSee('المريض السري')->assertDontSee('966551112223')->assertDontSee('ANS-');
        foreach ($queries as [$sql, $bindings]) {
            $this->assertFalse(str_contains($sql, 'users') && in_array($patient->id, $bindings, true), 'The patient is not even read.');
        }
        $this->assertStringNotContainsString('patient', json_encode(array_keys($page->original->getData())));

        $this->assertFalse(app(BookingService::class)->claim($companion, 'ANS-AAAAAAAA'));
        $this->assertTrue(app(BookingService::class)->claim($companion, $own->reference));
        $this->page($companion)->assertSee('ANS-BBBBBBBB')->assertDontSee('ANS-AAAAAAAA')->assertDontSee('المريض السري');
        $this->actingAs($companion)->get(route('portal.bookings'))->assertOk()->assertDontSee('المريض السري')->assertDontSee('ANS-AAAAAAAA');
    }

    // --- Demo and real ------------------------------------------------------------------------------

    /** @return array<string, array{0: string}> */
    public static function modes(): array
    {
        return ['off' => ['off'], 'demo' => ['demo'], 'live' => ['live']];
    }

    #[DataProvider('modes')]
    public function test_demo_and_real_bookings_never_mix_in_any_panel_or_mode(string $mode): void
    {
        config(['anis_booking.mode' => $mode]);
        $provider = $this->provider();
        $owner = User::factory()->patient()->create();
        foreach ([1, 2] as $i) {
            $this->booking($provider, 'ANS-REAL000'.$i, ['user_id' => $owner->id], "2026-12-07 0{$i}:00:00");
        }
        $this->booking($provider, 'ANS-DEMO0001', ['user_id' => $owner->id, 'is_demo' => true], '2026-12-07 01:00:00');
        $demo = $mode === 'demo';

        $admin = $this->page(User::factory()->admin()->create());
        $this->assertSame([2, $demo ? 1 : null], [$this->kpi($admin, 'real-upcoming'), $this->kpi($admin, 'demo-upcoming')]);

        $page = $this->page($provider->user);
        $this->assertSame([2, $demo ? 1 : null], [$this->kpi($page, 'real-upcomingCount'), $this->kpi($page, 'demo-upcomingCount')]);
        $kinds = $page->viewData('kinds');
        $this->assertSame(['ANS-REAL0001', 'ANS-REAL0002'], $kinds['real']['upcoming']->pluck('reference')->all());
        $this->assertSame($demo ? ['ANS-DEMO0001'] : null, isset($kinds['demo']) ? $kinds['demo']['upcoming']->pluck('reference')->all() : null);
        $demo ? $page->assertSee('تشغيل تجريبي.') : $page->assertDontSee('ANS-DEMO')->assertDontSee('تجريبي');

        // The beneficiary sees one kind only, as in "my bookings" (E5).
        $mine = $this->page($owner);
        $demo ? $mine->assertSee('ANS-DEMO0001')->assertDontSee('ANS-REAL')->assertSee('تشغيل تجريبي.') : $mine->assertSee('ANS-REAL0001')->assertDontSee('ANS-DEMO');
    }

    public function test_a_long_list_is_limited_while_its_total_is_exact(): void
    {
        $provider = $this->provider();
        for ($i = 0; $i < 60; $i++) {
            $this->booking($provider, sprintf('ANS-%08d', $i), [], CarbonImmutable::parse('2026-12-07')->addHours($i * 2)->toDateTimeString());
        }
        $page = $this->page($provider->user);
        $this->assertSame(60, $this->kpi($page, 'real-upcomingCount'));
        $this->assertCount(50, $page->viewData('kinds')['real']['upcoming']);
    }
}
