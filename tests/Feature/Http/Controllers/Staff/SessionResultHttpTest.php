<?php

namespace Tests\Feature\Http\Controllers\Staff;

use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\Service;
use App\Models\ServiceProvider;
use App\Models\User;
use App\Services\Booking\BookingService;
use App\Services\Sessions\SessionResults;
use App\SessionOutcome;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Tests\Support\RemovesRowsBlockingRollback;
use Tests\TestCase;

/**
 * The session result screens (SR-3, SR-4, SR-7): who reaches what, no content outside
 * the allowed pages, nothing cached, nothing flashed.
 */
class SessionResultHttpTest extends TestCase
{
    use DatabaseMigrations;
    use RemovesRowsBlockingRollback;

    private const SECRET = 'محتوى-سري-لا-يظهر';

    private const PHONE = '966551234567';

    private User $admin;

    private ServiceProvider $provider;

    private Booking $booking;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-12-06 08:00:00', 'UTC'));
        Http::preventStrayRequests();
        Notification::fake();
        $this->admin = User::factory()->admin()->create();
        $service = Service::factory()->active()->create(['duration_minutes' => 60]);
        $this->provider = ServiceProvider::factory()->create();
        $service->providers()->attach($this->provider);
        $this->booking = Booking::factory()->create([
            'service_id' => $service->id, 'reserved_provider_id' => $this->provider->id, 'status' => 'confirmed', 'phone' => self::PHONE,
            'starts_at' => '2026-12-06 07:00:00', 'ends_at' => '2026-12-06 08:00:00', 'duration_minutes' => 60,
            'reference' => 'ANS-AAAAAAAA', 'confirmed_at' => now()->subDay(), 'assigned_at' => now()->subDay(),
        ]);
    }

    private function recorded(): void
    {
        app(SessionResults::class)->record($this->provider->user, $this->booking->id, SessionOutcome::Incomplete, 'سبب '.self::SECRET, 'ملاحظة '.self::SECRET);
    }

    public function test_the_provider_routes_need_an_active_provider(): void
    {
        $routes = collect(Route::getRoutes()->getRoutes())->filter(fn ($route) => str_starts_with($route->uri(), 'staff/sessions'));
        $this->assertCount(4, $routes);
        foreach ($routes as $route) {
            $this->assertSame(['web', 'auth', 'role:staff', 'can:record-session-results'], $route->gatherMiddleware(), $route->uri());
            $url = '/'.str_replace('{booking}', 'ANS-AAAAAAAA', $route->uri());
            $this->actingAs($this->admin)->call($route->methods()[0], $url)->assertForbidden();
            $this->actingAs(User::factory()->patient()->create())->call($route->methods()[0], $url)->assertRedirect(route('portal'));
        }
    }

    public function test_the_provider_records_through_the_form_without_flashing_or_caching(): void
    {
        $this->actingAs($this->provider->user);
        $show = route('staff.sessions.show', 'ANS-AAAAAAAA');
        $this->get(route('staff.sessions.index'))->assertOk()->assertSee('بانتظار توثيقك');
        $this->get(route('staff.dashboard'))->assertSee('جلساتي')->assertSee($show);
        $page = $this->get($show)->assertOk()->assertSee('توثيق النتيجة');
        $this->assertStringContainsString('no-store', $page->headers->get('Cache-Control'));

        $this->from($show)->post(route('staff.sessions.store', 'ANS-AAAAAAAA'), ['outcome' => 'not_held', 'note' => self::SECRET])
            ->assertRedirect($show)->assertSessionHasErrors('reason')->assertSessionMissing('_old_input');
        $this->assertDatabaseCount('session_results', 0);

        $this->post(route('staff.sessions.store', 'ANS-AAAAAAAA'), ['outcome' => 'not_held', 'reason' => 'سبب '.self::SECRET, 'note' => self::SECRET])
            ->assertRedirect($show)->assertSessionHas('status');
        $mine = $this->get($show)->assertOk()->assertSee('لم تنعقد الجلسة')->assertSee(self::SECRET)->assertSee('طلب تصحيح');
        $this->assertStringContainsString('no-store', $mine->headers->get('Cache-Control'));
        $this->from($show)->post(route('staff.sessions.store', 'ANS-AAAAAAAA'), ['outcome' => 'completed'])
            ->assertSessionHasErrors(['result' => 'سُجلت نتيجة هذه الجلسة من قبل. لتغييرها اطلب تصحيحًا.']);

        $this->post(route('staff.sessions.correction', 'ANS-AAAAAAAA'), ['outcome' => 'completed', 'why' => 'خطأ في الاختيار'])->assertRedirect($show);
        $this->get($show)->assertSee('بانتظار قرار الإدارة')->assertDontSee('أرسل طلب التصحيح');
    }

    public function test_no_other_provider_reaches_the_session(): void
    {
        $this->recorded();
        $other = ServiceProvider::factory()->create()->user;
        $this->actingAs($other)->get(route('staff.sessions.show', 'ANS-AAAAAAAA'))->assertNotFound();
        $this->actingAs($other)->get(route('staff.sessions.index'))->assertDontSee('ANS-AAAAAAAA');
        $this->actingAs($other)->post(route('staff.sessions.correction', 'ANS-AAAAAAAA'), ['outcome' => 'completed', 'why' => 'محاولة'])
            ->assertSessionHasErrors('result');
    }

    public function test_the_administrator_sees_the_state_and_reads_content_only_after_a_documented_access(): void
    {
        $this->recorded();
        $this->actingAs($this->admin);
        $show = route('staff.bookings.show', 'ANS-AAAAAAAA');
        $this->get($show)->assertOk()->assertSee('لم تكتمل الجلسة')->assertSee('اطلاع موثّق')->assertDontSee(self::SECRET);

        $this->post(route('staff.bookings.result.view', 'ANS-AAAAAAAA'), ['why' => ''])->assertRedirect($show)->assertSessionHasErrors('result');
        $this->assertSame(0, AuditLog::query()->where('action', 'session_result.viewed')->count());

        $page = $this->post(route('staff.bookings.result.view', 'ANS-AAAAAAAA'), ['why' => 'متابعة طلب الجمعية'])->assertOk()->assertSee(self::SECRET);
        $this->assertStringContainsString('no-store', $page->headers->get('Cache-Control'));
        $this->get($show)->assertSee('سبب الاطلاع: متابعة طلب الجمعية')->assertDontSee(self::SECRET);

        $this->post(route('staff.bookings.result.review', 'ANS-AAAAAAAA'), ['why' => 'بعد إجراءات الجمعية'])->assertRedirect($show);
        $this->get($show)->assertSee('مراجعة مفتوحة بانتظار تصحيح المرشد')->assertDontSee('افتح المراجعة');
        $review = app(SessionResults::class)->requestCorrection($this->provider->user, $this->booking->id, SessionOutcome::Completed, null, null, 'تصحيح');
        $this->post(route('staff.bookings.result.approve', ['ANS-AAAAAAAA', $review->id]), ['why' => ''])->assertSessionHasErrors('result');
        $this->post(route('staff.bookings.result.approve', ['ANS-AAAAAAAA', $review->id]), ['why' => 'معتمد'])->assertRedirect($show);
        $this->get($show)->assertSee('اكتملت الجلسة')->assertSee('٢');

        $this->booking->forceFill(['status' => 'no_show'])->save();
        $this->get($show)->assertSee('تعارض يحتاج مراجعة');
    }

    public function test_the_administrator_lists_open_reviews_of_one_kind_without_content(): void
    {
        $this->recorded();
        $list = route('staff.bookings.reviews');
        $this->actingAs($this->admin)->get($list)->assertOk()->assertSee('لا توجد مراجعات أو طلبات تصحيح معلّقة');
        $this->get(route('staff.bookings.show', 'ANS-AAAAAAAA'))->assertSee('لا تكتب اسم المستفيد أو حالته');

        $correction = app(SessionResults::class)->requestCorrection($this->provider->user, $this->booking->id, SessionOutcome::Completed, 'م '.self::SECRET, 'ن '.self::SECRET, 'ل '.self::SECRET);
        $this->get($list)->assertSee('ANS-AAAAAAAA')->assertSee('طلب تصحيح من المرشد')->assertSee('بانتظار قرار الإدارة')
            ->assertSee(route('staff.bookings.show', 'ANS-AAAAAAAA'))->assertDontSee(self::SECRET);
        $this->get(route('staff.bookings.reviews', ['kind' => 'demo']))->assertDontSee('ANS-AAAAAAAA');

        app(SessionResults::class)->reject($this->admin, $correction->id, 'لا تغيير');
        app(SessionResults::class)->openReview($this->admin, $this->booking->id, 'سبب '.self::SECRET);
        $this->get($list)->assertSee('مراجعة من الإدارة')->assertSee('مراجعة مفتوحة بانتظار تصحيح المرشد')->assertDontSee(self::SECRET);
    }

    public function test_a_review_of_another_booking_is_not_reachable(): void
    {
        $this->recorded();
        $review = app(SessionResults::class)->openReview($this->admin, $this->booking->id, 'مراجعة');
        $other = Booking::factory()->create(['reference' => 'ANS-BBBBBBBB', 'service_id' => $this->booking->service_id, 'reserved_provider_id' => $this->provider->id]);
        $this->actingAs($this->admin)->post(route('staff.bookings.result.reject', [$other->reference, $review->id]), ['why' => 'سبب'])->assertNotFound();
    }

    public function test_the_beneficiary_sees_a_simplified_status_only(): void
    {
        $patient = User::factory()->patient()->create(['phone' => self::PHONE]);
        $this->assertTrue(app(BookingService::class)->claim($patient, 'ANS-AAAAAAAA'));
        $mine = fn () => $this->actingAs($patient)->get(route('portal.bookings'))->assertOk();

        $this->travelTo(CarbonImmutable::parse('2026-12-06 06:00:00', 'UTC'));
        $mine()->assertSee('موعد مؤكد');
        $this->travelTo(CarbonImmutable::parse('2026-12-06 08:00:00', 'UTC'));
        $this->booking->forceFill(['status' => 'no_show'])->save();
        $mine()->assertSee('بانتظار التوثيق')->assertDontSee('لم يحضر');

        $this->recorded();
        $mine()->assertSee('لم تكتمل الجلسة')->assertDontSee(self::SECRET);
        // A provider's pending correction is not a review: nothing changes for the beneficiary.
        $correction = app(SessionResults::class)->requestCorrection($this->provider->user, $this->booking->id, SessionOutcome::Completed, 'م '.self::SECRET, null, 'ل '.self::SECRET);
        $mine()->assertSee('لم تكتمل الجلسة')->assertDontSee('قيد المراجعة')->assertDontSee(self::SECRET);

        app(SessionResults::class)->reject($this->admin, $correction->id, 'لا تغيير');
        $results = app(SessionResults::class);
        $review = $results->openReview($this->admin, $this->booking->id, 'سبب داخلي '.self::SECRET);
        $mine()->assertSee('قيد المراجعة')->assertDontSee('لم تكتمل الجلسة')->assertDontSee(self::SECRET);
        // Closed without change: the approved result shows again.
        $results->reject($this->admin, $review->id, 'لا تغيير');
        $mine()->assertSee('لم تكتمل الجلسة')->assertDontSee('قيد المراجعة');

        // The author's answer keeps the review open; its approval shows the new version.
        $review = $results->openReview($this->admin, $this->booking->id, 'مراجعة ثانية');
        $results->requestCorrection($this->provider->user, $this->booking->id, SessionOutcome::Completed, null, null, 'ج '.self::SECRET);
        $mine()->assertSee('قيد المراجعة');
        $results->approve($this->admin, $review->id, 'معتمد');
        $mine()->assertSee('اكتملت الجلسة')->assertDontSee('قيد المراجعة')->assertDontSee(self::SECRET);

        $this->booking->forceFill(['status' => 'cancelled'])->save();
        $mine()->assertSee('ملغى');
    }
}
