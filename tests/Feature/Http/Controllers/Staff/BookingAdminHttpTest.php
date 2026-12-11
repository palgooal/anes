<?php

namespace Tests\Feature\Http\Controllers\Staff;

use App\Models\AvailabilityBlock;
use App\Models\AvailabilityRule;
use App\Models\Booking;
use App\Models\Service;
use App\Models\ServiceProvider;
use App\Models\SessionResultReview;
use App\Models\User;
use App\Services\Availability\AvailabilityService;
use App\Services\Booking\BookingAdmin;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use RuntimeException;
use Tests\Support\RemovesRowsBlockingRollback;
use Tests\TestCase;

/**
 * The E5 screens: permission on every route, separation of demo and real bookings,
 * refusals, "my bookings" and a provider's own availability.
 */
class BookingAdminHttpTest extends TestCase
{
    use DatabaseMigrations;
    use RemovesRowsBlockingRollback;

    private User $admin;

    private Service $service;

    private ServiceProvider $provider;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-12-01 06:00:00', 'UTC'));
        Http::preventStrayRequests();
        Notification::fake();
        $this->admin = User::factory()->admin()->create();
        $this->service = Service::factory()->active()->create(['duration_minutes' => 60]);
        $this->provider = ServiceProvider::factory()->create();
        $this->service->providers()->attach($this->provider);
        app(AvailabilityService::class)->createRule($this->admin, $this->provider, $this->rule());
    }

    private function rule(array $extra = []): array
    {
        return $extra + ['weekday' => 0, 'start_time' => '09:00', 'end_time' => '16:00', 'delivery_method' => 'remote', 'effective_from' => '2026-12-01'];
    }

    private function booking(string $reference, array $extra = []): Booking
    {
        return Booking::factory()->create($extra + [
            'service_id' => $this->service->id, 'reserved_provider_id' => $this->provider->id, 'status' => 'confirmed', 'reference' => $reference,
            'starts_at' => '2026-12-06 07:00:00', 'ends_at' => '2026-12-06 08:00:00', 'duration_minutes' => 60, 'confirmed_at' => now()->subDay(),
        ]);
    }

    public function test_every_booking_route_needs_an_active_administrator(): void
    {
        $booking = $this->booking('ANS-AAAAAAAA');
        $review = SessionResultReview::factory()->create(['booking_id' => $booking->id]);
        $routes = collect(Route::getRoutes()->getRoutes())->filter(fn ($route) => str_starts_with($route->uri(), 'staff/bookings'));
        // 20 booking routes, plus the meeting card R11, end R9 and switch R10 (RTC-06 group 5).
        $this->assertCount(23, $routes);
        foreach ($routes as $route) {
            $this->assertSame(['web', 'auth', 'role:staff', 'can:manage-bookings'], $route->gatherMiddleware(), $route->uri());
            $url = '/'.str_replace(['{booking}', '{review}'], ['ANS-AAAAAAAA', $review->id], $route->uri());
            $this->actingAs($this->provider->user)->call($route->methods()[0], $url)->assertForbidden();
            $this->actingAs(User::factory()->patient()->create())->call($route->methods()[0], $url)->assertRedirect(route('portal'));
        }
    }

    public function test_the_list_never_mixes_demo_and_real_bookings(): void
    {
        $this->booking('ANS-AAAAAAAA');
        $this->booking('ANS-DDDDDDDD', ['is_demo' => true]);
        $this->booking('ANS-CCCCCCCC', ['status' => 'held', 'reference' => null]);
        $this->actingAs($this->admin);
        $this->get(route('staff.bookings.index'))->assertOk()->assertSee('ANS-AAAAAAAA')->assertDontSee('ANS-DDDDDDDD')->assertDontSee('تشغيل تجريبي.')->assertDontSee('حجز مؤقت دون رقم');
        $this->get(route('staff.bookings.index', ['kind' => 'demo']))->assertOk()->assertSee('ANS-DDDDDDDD')->assertDontSee('ANS-AAAAAAAA')->assertSee('تشغيل تجريبي.');
        $this->get(route('staff.bookings.index', ['status' => 'held']))->assertSee('حجز مؤقت دون رقم')->assertDontSee('ANS-AAAAAAAA');
        $this->get(route('staff.bookings.show', 'ANS-DDDDDDDD'))->assertOk()->assertSee('تشغيل تجريبي.');
        $this->get(route('staff.bookings.show', 'ANS-ZZZZZZZZ'))->assertNotFound();
    }

    public function test_filters_and_search_narrow_the_list_and_keep_the_phone_out_of_the_url(): void
    {
        $this->booking('ANS-AAAAAAAA', ['phone' => '966551234567']);
        $this->booking('ANS-BBBBBBBB', ['status' => 'cancelled', 'starts_at' => '2026-12-07 21:30:00', 'ends_at' => '2026-12-07 22:30:00', 'assigned_at' => now()]);
        $this->actingAs($this->admin);
        $only = function (array $query, ?string $shown): void {
            $page = $this->get(route('staff.bookings.index', $query))->assertOk();
            foreach (['ANS-AAAAAAAA', 'ANS-BBBBBBBB'] as $reference) {
                $shown === $reference ? $page->assertSee($reference) : $page->assertDontSee($reference);
            }
        };
        $only(['status' => 'confirmed'], 'ANS-AAAAAAAA');
        $only(['needs' => 'assign'], 'ANS-AAAAAAAA');
        $only(['needs' => 'attention'], null);
        // Local days: 21:30 UTC is already 8 December in Riyadh.
        $only(['from' => '2026-12-08', 'to' => '2026-12-08'], 'ANS-BBBBBBBB');
        $only(['to' => '2026-12-06'], 'ANS-AAAAAAAA');
        $only(['service' => Service::factory()->create()->id], null);
        $this->get(route('staff.bookings.index', ['from' => '2026-99-99', 'status' => 'x', 'service' => 'a']))->assertOk()->assertSee('ANS-AAAAAAAA');

        $target = $this->post(route('staff.bookings.search'), ['q' => '٠٥٥١٢٣٤٥٦٧'])->assertRedirect()->headers->get('Location');
        $this->assertSame(route('staff.bookings.index', ['search' => 1]), $target);
        $only(['search' => 1], 'ANS-AAAAAAAA');
        $this->post(route('staff.bookings.search'), ['q' => 'ans-bbbbbbbb']);
        $only(['search' => 1], 'ANS-BBBBBBBB');
    }

    public function test_the_administrator_works_through_the_forms(): void
    {
        $booking = $this->booking('ANS-AAAAAAAA');
        $this->actingAs($this->admin);
        $show = route('staff.bookings.show', 'ANS-AAAAAAAA');
        $this->get($show)->assertOk()->assertSee('إسناد المرشد')->assertSee($booking->phone)->assertSee('السعة محجوزة لدى');
        $this->post(route('staff.bookings.assign', 'ANS-AAAAAAAA'), ['provider' => $this->provider->id])->assertRedirect($show)->assertSessionHas('status');
        $this->get($show.'?date=2026-12-06')->assertOk()->assertSee('2026-12-06T10:00:00+00:00')->assertSee('المرشد نفسه متاح');
        $this->post(route('staff.bookings.reschedule', 'ANS-AAAAAAAA'), ['starts_at' => '2026-12-06T10:00:00+00:00', 'keep' => '1'])->assertRedirect($show);
        $this->assertSame('10:00', $booking->fresh()->starts_at->format('H:i'));
        foreach (['', 'tomorrow', '2026-12-06', ['x']] as $bad) {
            $this->from($show)->post(route('staff.bookings.reschedule', 'ANS-AAAAAAAA'), ['starts_at' => $bad])->assertRedirect($show)->assertSessionHasErrors('booking');
        }
        $this->from($show)->post(route('staff.bookings.cancel', 'ANS-AAAAAAAA'), ['form' => 'cancel', 'reason' => 'قصير'])->assertSessionHasErrors('booking');
        $this->from($show)->followingRedirects()->post(route('staff.bookings.cancel', 'ANS-AAAAAAAA'), ['form' => 'cancel', 'reason' => 'قصير'])->assertSee('اكتب السبب');
        $this->post(route('staff.bookings.resend', 'ANS-AAAAAAAA'))->assertRedirect($show);
        $this->post(route('staff.bookings.cancel', 'ANS-AAAAAAAA'), ['reason' => 'طلب المستفيد عبر واتساب'])->assertRedirect($show);
        $this->get($show)->assertSee('إعادة جدولة')->assertSee('السبب: طلب المستفيد عبر واتساب')->assertDontSee('ألغِ الحجز');

        $started = $this->booking('ANS-BBBBBBBB');
        $this->travelTo(CarbonImmutable::parse('2026-12-06 07:30:00', 'UTC'));
        $this->get(route('staff.bookings.show', 'ANS-BBBBBBBB'))->assertSee('إغلاق الحجز إداريًا')->assertDontSee('إعادة الإسناد');
        $this->post(route('staff.bookings.close', 'ANS-BBBBBBBB'), ['result' => 'cancelled'])->assertStatus(422);
        $this->post(route('staff.bookings.close', 'ANS-BBBBBBBB'), ['result' => 'no_show'])->assertRedirect();
        $this->assertSame('no_show', $started->fresh()->status);
    }

    public function test_the_new_booking_page_follows_the_gate(): void
    {
        $this->actingAs($this->admin);
        $create = route('staff.bookings.create', ['service' => $this->service->id, 'date' => '2026-12-06']);
        $this->get($create)->assertOk()->assertSee('الحجز غير متاح حاليًا')->assertDontSee('أكّد الحجز');

        config(['anis_booking.mode' => 'demo', 'anis_booking.demo_phones' => ['966551234567']]);
        $this->get(route('staff.bookings.index'))->assertSee('حجز جديد');
        $this->get($create)->assertOk()->assertSee('رقم جوال مصرح به')->assertSee('2026-12-06T07:00:00+00:00')
            ->assertSee('البريد الإلكتروني (اختياري)')->assertSee('أقرّ بأني تحققت من هوية المستفيد');
        $this->get(route('staff.bookings.create', ['service' => $this->service->id, 'date' => '2026-12-07']))->assertSee('لا مواعيد متاحة');
    }

    public function test_the_administrator_enters_a_booking_through_the_form(): void
    {
        config(['anis_booking.mode' => 'demo', 'anis_booking.demo_phones' => ['966551234567']]);
        $this->actingAs($this->admin);
        $create = route('staff.bookings.create', ['service' => $this->service->id, 'date' => '2026-12-06']);
        $fields = ['service_id' => $this->service->id, 'starts_at' => '2026-12-06T07:00:00+00:00', 'name' => 'اسم تجريبي', 'phone' => '0551234567',
            'email' => '', 'city' => 'الرياض', 'hospital' => 'مستشفى تجريبي', 'age' => '٧٠', 'gender' => 'male'];

        $this->from($create)->post(route('staff.bookings.store'), ['name' => ''] + $fields)
            ->assertRedirect($create)->assertSessionHasErrors(['name', 'attested'])->assertSessionDoesntHaveErrors(['email', 'age']);
        $this->from($create)->post(route('staff.bookings.store'), ['email' => 'not-an-email', 'attested' => '1'] + $fields)->assertSessionHasErrors('email');
        $this->assertDatabaseCount('bookings', 0);

        $response = $this->post(route('staff.bookings.store'), ['attested' => '1'] + $fields);
        $booking = Booking::query()->sole();
        $response->assertRedirect(route('staff.bookings.show', $booking->reference))->assertSessionHas('status');
        $this->assertSame(['966551234567', 70, null], [$booking->phone, $booking->age, $booking->email]);
        $this->get(route('staff.bookings.show', $booking->reference))->assertOk()->assertSee('بانتظار الإسناد')->assertSee('لم يُدخل')
            ->assertSee('حجز إداري نيابةً عن المستفيد')->assertSee('دون رمز تحقق');

        $this->from($create)->post(route('staff.bookings.store'), ['attested' => '1'] + $fields)
            ->assertRedirect($create)->assertSessionHasErrors(['booking' => 'الموعد غير متاح. اختر موعدًا آخر.']);
    }

    public function test_a_database_failure_returns_the_general_message_without_details(): void
    {
        $this->booking('ANS-AAAAAAAA');
        $this->mock(BookingAdmin::class)->shouldReceive('assign')->andThrow(new RuntimeException('secret detail'));
        $this->actingAs($this->admin)->post(route('staff.bookings.assign', 'ANS-AAAAAAAA'), ['provider' => 1])
            ->assertRedirect()->assertSessionHasErrors(['booking' => 'تعذّر حفظ العملية، حاول مرة أخرى.']);
    }

    public function test_tomorrows_reminders_list_only_confirmed_bookings_of_one_kind(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-05 06:00:00', 'UTC'));
        $this->booking('ANS-AAAAAAAA', ['phone' => '966551234567', 'confirmed_at' => now()->subDays(2)]);
        $this->booking('ANS-BBBBBBBB', ['status' => 'cancelled']);
        $this->booking('ANS-CCCCCCCC', ['starts_at' => '2026-12-06 21:00:00', 'ends_at' => '2026-12-06 22:00:00']);
        $this->booking('ANS-DDDDDDDD', ['is_demo' => true]);
        $this->booking('ANS-EEEEEEEE', ['confirmed_at' => '2026-12-05 08:00:00']);
        $this->actingAs($this->admin);
        $page = $this->get(route('staff.bookings.reminders'))->assertOk()->assertSee('ANS-AAAAAAAA')->assertSee('https://wa.me/966551234567?text=', false)
            ->assertSee('لا يُغلق متطلب التذكير الآلي')->assertSee('لا تذكير: حُدد الموعد');
        foreach (['ANS-BBBBBBBB', 'ANS-CCCCCCCC', 'ANS-DDDDDDDD'] as $hidden) {
            $page->assertDontSee($hidden);
        }
        $this->assertStringNotContainsString(rawurlencode($this->service->name), $page->getContent(), 'The message names no service.');
        $this->post(route('staff.bookings.reminded', 'ANS-AAAAAAAA'))->assertRedirect(route('staff.bookings.reminders'));
        $this->get(route('staff.bookings.reminders'))->assertSee('سُجل التذكير')->assertDontSee('https://wa.me/966551234567?text=', false);
        $this->post(route('staff.bookings.reminded', 'ANS-EEEEEEEE'))->assertSessionHasErrors('booking');
        $this->get(route('staff.bookings.reminders', ['kind' => 'demo']))->assertSee('ANS-DDDDDDDD')->assertDontSee('ANS-AAAAAAAA');
        Notification::assertNothingSent();
    }

    public function test_the_readiness_page_shows_the_gate_and_changes_nothing(): void
    {
        $this->actingAs($this->admin);
        $this->get(route('staff.bookings.readiness'))->assertOk()->assertSee('جاهزة')->assertSee('معطّل')->assertSee('مغلقة')->assertSee('MariaDB 11.4');
        config(['anis_booking.mode' => 'live']);
        $this->get(route('staff.bookings.readiness'))->assertSee('مغلقة')->assertSee('التشغيل الحقيقي مغلق');
        config(['anis_booking.mode' => 'demo', 'anis_booking.slot_interval' => 20]);
        $this->get(route('staff.bookings.readiness'))->assertSee('مفتوحة')->assertSee('غير متحقق');
    }

    // --- A beneficiary's bookings --------------------------------------------------------------------

    public function test_my_bookings_needs_a_signed_in_beneficiary_and_proof(): void
    {
        $this->get(route('portal.bookings'))->assertRedirect(route('login'));
        $this->actingAs($this->admin)->get(route('portal.bookings'))->assertRedirect(route('staff.dashboard'));

        $this->booking('ANS-AAAAAAAA', ['phone' => '966551234567', 'name' => 'اسم المستفيد', 'city' => 'مدينة المستفيد']);
        $owner = User::factory()->patient()->create(['phone' => '966551234567']);
        $this->actingAs($owner)->get(route('portal.bookings'))->assertOk()->assertDontSee('ANS-AAAAAAAA')->assertDontSee('لوحة الإدارة')->assertDontSee(route('staff.team'));

        $unknown = $this->from(route('portal.bookings'))->post(route('portal.bookings.store'), ['reference' => 'ANS-ZZZZZZZZ']);
        $error = 'تعذّر إضافة الحجز. تأكد من الرقم المرجعي، ومن دخولك برقم الجوال الذي حجزت به.';
        $unknown->assertRedirect(route('portal.bookings'))->assertSessionHasErrors(['reference' => $error]);
        $stranger = User::factory()->patient()->create(['phone' => '966551234568']);
        $this->actingAs($stranger)->post(route('portal.bookings.store'), ['reference' => 'ANS-AAAAAAAA'])->assertSessionHasErrors(['reference' => $error]);

        $this->actingAs($owner)->post(route('portal.bookings.store'), ['reference' => 'ANS-AAAAAAAA'])->assertRedirect(route('portal.bookings'));
        $this->get(route('portal.bookings'))->assertSee('ANS-AAAAAAAA')->assertSee('بانتظار الإسناد')->assertSee('2026-12-06 10:00')
            ->assertDontSee('اسم المستفيد')->assertDontSee('مدينة المستفيد')->assertDontSee($this->provider->user->name);
    }

    public function test_guessing_references_is_limited(): void
    {
        $this->actingAs(User::factory()->patient()->create(['phone' => '966551234567']));
        for ($i = 0; $i < 5; $i++) {
            $this->post(route('portal.bookings.store'), ['reference' => 'ANS-ZZZZZZZZ'])->assertRedirect();
        }
        $this->post(route('portal.bookings.store'), ['reference' => 'ANS-ZZZZZZZZ'])->assertStatus(429);
        $this->travel(61)->seconds();
        $this->post(route('portal.bookings.store'), ['reference' => ['x']])->assertSessionHasErrors('reference');
    }

    public function test_the_guide_appears_only_after_assignment_and_only_to_the_proven_owner(): void
    {
        $booking = $this->booking('ANS-AAAAAAAA', ['phone' => '966551234567', 'assigned_at' => now()]);
        $name = $this->provider->user->name;
        $owner = User::factory()->patient()->create(['phone' => '966551234567']);
        $this->actingAs($owner)->get(route('portal.bookings'))->assertDontSee($name);
        $this->post(route('portal.bookings.store'), ['reference' => 'ANS-AAAAAAAA']);
        $this->get(route('portal.bookings'))->assertSee('المرشد: '.$name)->assertDontSee($this->provider->user->email)->assertDontSee($this->provider->user->phone);
        $this->actingAs(User::factory()->patient()->create(['phone' => '966551234568']))->get(route('portal.bookings'))->assertDontSee($name);
        foreach ([['assigned_at' => null], ['assigned_at' => now(), 'status' => 'cancelled']] as $hidden) {
            $booking->forceFill($hidden)->save();
            $this->actingAs($owner)->get(route('portal.bookings'))->assertSee('ANS-AAAAAAAA')->assertDontSee($name);
        }
    }

    public function test_the_page_proposes_only_actions_the_server_accepts(): void
    {
        $this->booking('ANS-AAAAAAAA');
        $this->actingAs($this->admin);
        $show = fn () => $this->get(route('staff.bookings.show', 'ANS-AAAAAAAA'))->assertOk();
        $show()->assertDontSee('تحتاج معالجة:')->assertSee('إسناد المرشد')->assertSee('اعرض المواعيد المتاحة');

        foreach ([['is_active' => false], ['is_active' => true, 'supports_remote' => false, 'supports_in_person' => true]] as $change) {
            $this->service->forceFill($change)->save();
            $show()->assertSee('أعد تفعيل الخدمة')->assertSee('ألغِ الحجز')->assertDontSee('إسناد المرشد')->assertDontSee('اعرض المواعيد المتاحة');
            $this->get(route('staff.bookings.index', ['needs' => 'attention']))->assertSee('ANS-AAAAAAAA');
        }
        $this->service->forceFill(['supports_remote' => true])->save();
        $this->provider->user->forceFill(['status' => 'suspended'])->save();
        $show()->assertSee('مقدم الخدمة لم يعد صالحًا')->assertSee('إسناد المرشد')->assertSee('ألغِ الحجز');

        $this->travelTo(CarbonImmutable::parse('2026-12-06 07:30:00', 'UTC'));
        $show()->assertSee('الجلسة جارية')->assertSee('إغلاق الحجز إداريًا')->assertDontSee('ألغِ الحجز')->assertDontSee('إسناد المرشد');
        $this->get(route('staff.bookings.index', ['needs' => 'attention']))->assertSee('ANS-AAAAAAAA');
    }

    public function test_the_pages_offer_no_message_the_mode_does_not_allow(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-05 06:00:00', 'UTC'));
        $this->booking('ANS-AAAAAAAA', ['phone' => '966551234567', 'confirmed_at' => now()->subDays(2)]);
        $this->booking('ANS-DDDDDDDD', ['phone' => '966551234568', 'confirmed_at' => now()->subDays(2), 'is_demo' => true]);
        config(['anis_booking.mode' => 'demo', 'anis_booking.demo_phones' => ['966551234567']]);
        $this->actingAs($this->admin);
        foreach (['ANS-AAAAAAAA', 'ANS-DDDDDDDD'] as $reference) {
            $this->get(route('staff.bookings.show', $reference))->assertSee('المراسلة غير متاحة')->assertDontSee('https://wa.me/9665', false)->assertDontSee('أعد إرسال إشعار التأكيد');
            $this->post(route('staff.bookings.resend', $reference))->assertSessionHasErrors('booking');
        }
        foreach ([[], ['kind' => 'demo']] as $query) {
            $this->get(route('staff.bookings.reminders', $query))->assertOk()->assertDontSee('https://wa.me/', false)->assertDontSee('>سجّل التذكير<', false);
        }
        config(['anis_booking.demo_phones' => ['966551234568']]);
        $this->get(route('staff.bookings.show', 'ANS-DDDDDDDD'))->assertSee('https://wa.me/966551234568', false);
        Notification::assertNothingSent();
    }

    // --- A provider's own availability ---------------------------------------------------------------

    public function test_a_provider_reaches_only_their_own_availability(): void
    {
        $other = ServiceProvider::factory()->create();
        $service = app(AvailabilityService::class);
        $rule = $service->createRule($this->admin, $other, $this->rule());
        $leave = $service->createBlock($this->admin, $other, ['shape' => 'days', 'start_date' => '2026-12-20', 'end_date' => '2026-12-20']);
        $closure = $service->createBlock($this->admin, null, ['shape' => 'days', 'start_date' => '2026-12-21', 'end_date' => '2026-12-21', 'reason' => 'إغلاق عام معلن']);
        $this->actingAs($this->provider->user);

        $this->get(route('staff.availability.index'))->assertRedirect(route('staff.availability.show', $this->provider));
        $this->get(route('staff.availability.show', $this->provider))->assertOk()->assertSee('توافري')->assertDontSee(route('staff.team'))->assertDontSee(route('staff.services.index'));
        $this->post(route('staff.availability.rules.store', $this->provider), $this->rule(['weekday' => 1]))->assertRedirect()->assertSessionHas('status');
        $this->get(route('staff.availability.closures'))->assertOk()->assertSee('إغلاق عام معلن')->assertDontSee('أضف الإغلاق')->assertDontSee(route('staff.availability.blocks.edit', $closure));

        $count = [AvailabilityRule::query()->count(), AvailabilityBlock::query()->count()];
        $this->get(route('staff.availability.show', $other))->assertNotFound();
        $this->get(route('staff.availability.show', 9999))->assertNotFound();
        $this->post(route('staff.availability.rules.store', $other), $this->rule(['weekday' => 2]))->assertNotFound();
        $this->post(route('staff.availability.leave.store', $other), ['shape' => 'days', 'start_date' => '2026-12-25', 'end_date' => '2026-12-25'])->assertNotFound();
        $this->get(route('staff.availability.rules.edit', $rule))->assertNotFound();
        $this->put(route('staff.availability.rules.update', $rule), $this->rule(['weekday' => 2]))->assertNotFound();
        $this->delete(route('staff.availability.rules.destroy', $rule))->assertNotFound();
        foreach ([$leave, $closure] as $block) {
            $this->get(route('staff.availability.blocks.edit', $block))->assertNotFound();
            $this->put(route('staff.availability.blocks.update', $block), ['shape' => 'days', 'start_date' => '2026-12-20', 'end_date' => '2026-12-25', 'reason' => 'محاولة غير مسموحة'])->assertNotFound();
            $this->delete(route('staff.availability.blocks.destroy', $block))->assertNotFound();
        }
        $this->post(route('staff.availability.closures.store'), ['shape' => 'days', 'start_date' => '2026-12-25', 'end_date' => '2026-12-25', 'reason' => 'محاولة غير مسموحة'])->assertForbidden();
        $this->assertSame($count, [AvailabilityRule::query()->count(), AvailabilityBlock::query()->count()]);
    }

    public function test_accounts_that_may_not_provide_services_reach_no_availability(): void
    {
        $this->actingAs(User::factory()->create())->get(route('staff.availability.index'))->assertForbidden(); // no profile
        $this->provider->user->forceFill(['role' => 'medical'])->save();
        $this->actingAs($this->provider->user->fresh())->get(route('staff.availability.show', $this->provider))->assertForbidden();
    }

    public function test_affected_bookings_are_linked_for_the_administrator_and_only_named_for_the_provider(): void
    {
        $this->booking('ANS-AAAAAAAA');
        $rule = AvailabilityRule::query()->sole();
        $page = route('staff.availability.show', $this->provider);
        $this->actingAs($this->admin)->from($page)->followingRedirects()->delete(route('staff.availability.rules.destroy', $rule))
            ->assertSee(route('staff.bookings.show', 'ANS-AAAAAAAA'));
        $this->actingAs($this->provider->user)->from($page)->followingRedirects()->delete(route('staff.availability.rules.destroy', $rule))
            ->assertSee('ANS-AAAAAAAA')->assertSee('أبلغ الإدارة')->assertDontSee(route('staff.bookings.show', 'ANS-AAAAAAAA'));
        $this->assertModelExists($rule);
    }

    public function test_the_dashboards_link_the_new_pages_by_permission(): void
    {
        $pages = ['staff.bookings.index', 'staff.availability.index', 'portal.bookings'];
        $links = function (User $user, string $route) use ($pages): array {
            $html = $this->actingAs($user)->get(route($route))->assertOk()->getContent();

            return array_values(array_filter($pages, fn ($page) => str_contains($html, 'href="'.route($page).'"')));
        };
        $this->assertSame(['staff.bookings.index'], $links($this->admin, 'staff.dashboard'));
        $this->assertSame(['staff.availability.index'], $links($this->provider->user, 'staff.dashboard'));
        $this->assertSame([], $links(User::factory()->create(), 'staff.dashboard'));
        $this->assertSame(['portal.bookings'], $links(User::factory()->patient()->create(), 'portal'));
    }
}
