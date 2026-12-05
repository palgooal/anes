<?php

namespace Tests\Feature\Http\Controllers\Staff;

use App\AccountStatus;
use App\Models\Booking;
use App\Models\BookingMeetingLink;
use App\Models\Service;
use App\Models\ServiceProvider;
use App\Models\User;
use App\Services\Availability\AvailabilityService;
use App\Services\Booking\BookingAdmin;
use App\Services\Booking\BookingRefused;
use App\Services\Booking\MeetingLinkFailure;
use App\Services\Catalog\ProviderManager;
use App\Services\Catalog\ServiceManager;
use App\UserRole;
use Carbon\CarbonImmutable;
use ErrorException;
use Illuminate\Contracts\Encryption\EncryptException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Encryption\Encrypter;
use Illuminate\Foundation\Http\Kernel as HttpKernel;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Illuminate\View\ViewException;
use LogicException;
use Mockery;
use Monolog\Handler\TestHandler;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\RemovesRowsBlockingRollback;
use Tests\TestCase;
use Throwable;

/**
 * LNK-4 and the owner's controls 1 to 7: who sees the meeting link, where, and how it is
 * entered, opened and kept out of the session, the logs and the cache.
 */
class MeetingLinkHttpTest extends TestCase
{
    use DatabaseMigrations;
    use RemovesRowsBlockingRollback;

    private const URL = 'https://meet.example.test/room-41?pwd=SECRETTOKEN';

    private User $admin;

    private Service $service;

    private ServiceProvider $provider;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-12-06 06:00:00', 'UTC'));
        Http::preventStrayRequests();
        Notification::fake();
        $this->admin = User::factory()->admin()->create();
        $this->service = Service::factory()->active()->create(['name' => 'خدمة فعلية', 'duration_minutes' => 60]);
        $this->provider = $this->provider();
        $this->owner = User::factory()->patient()->create();
    }

    private function provider(): ServiceProvider
    {
        $provider = ServiceProvider::factory()->create(['user_id' => User::factory()->role(UserRole::Guide)->create()->id]);
        $this->service->providers()->attach($provider);

        return $provider;
    }

    private function booking(array $extra = [], string $start = '2026-12-07 07:00:00'): Booking
    {
        $start = CarbonImmutable::parse($start, 'UTC');

        return Booking::factory()->create($extra + [
            'service_id' => $this->service->id, 'reserved_provider_id' => $this->provider->id, 'status' => 'confirmed',
            'reference' => 'ANS-'.strtoupper(fake()->unique()->lexify('????????')), 'user_id' => $this->owner->id, 'phone' => $this->owner->phone,
            'starts_at' => $start, 'ends_at' => $start->addHour(), 'duration_minutes' => 60, 'confirmed_at' => now()->subDays(3), 'assigned_at' => now()->subDay(),
        ]);
    }

    private function linked(array $extra = [], string $start = '2026-12-07 07:00:00'): Booking
    {
        $booking = $this->booking($extra, $start);
        app(BookingAdmin::class)->setMeetingLink($this->admin, $booking->id, self::URL);

        return $booking;
    }

    private function providerPage(?User $user = null): TestResponse
    {
        return $this->actingAs($user ?? $this->provider->user)->get(route('staff.dashboard'))->assertOk();
    }

    private function ownerPages(?User $user = null): array
    {
        $user ??= $this->owner;

        return [$this->actingAs($user)->get(route('portal'))->assertOk(), $this->actingAs($user)->get(route('portal.bookings'))->assertOk()];
    }

    private function assertJoinButton(TestResponse $page): void
    {
        $page->assertSee('انضم إلى الجلسة');
        $this->assertMatchesRegularExpression('#<a [^>]*href="https://meet\.example\.test/room-41\?pwd=SECRETTOKEN" target="_blank" rel="noopener noreferrer" referrerpolicy="no-referrer">انضم إلى الجلسة</a>#u', $page->getContent());
    }

    private function assertNoLink(TestResponse $page): void
    {
        $page->assertDontSee('SECRETTOKEN', false)->assertDontSee('انضم إلى الجلسة');
    }

    private function assertNotCached(TestResponse $page): void
    {
        $this->assertStringContainsString('no-store', $page->headers->get('Cache-Control'));
    }

    // --- The administrator (LNK-2) ------------------------------------------------------------

    public function test_the_administrator_sets_replaces_and_removes_the_link_from_the_booking_page(): void
    {
        $booking = $this->booking();
        $page = $this->actingAs($this->admin)->get(route('staff.bookings.show', $booking->reference))->assertOk()->assertSee('دون رابط')->assertSee('احفظ الرابط');
        $this->assertNotCached($page);

        $this->post(route('staff.bookings.meeting-link', $booking->reference), ['meeting_url' => self::URL])
            ->assertRedirect(route('staff.bookings.show', $booking->reference))->assertSessionHas('status');
        $page = $this->get(route('staff.bookings.show', $booking->reference))->assertSee('الرابط جاهز')->assertSee('استبدل الرابط')->assertSee('إضافة رابط الجلسة');
        $this->assertMatchesRegularExpression('#href="https://meet\.example\.test/room-41\?pwd=SECRETTOKEN" target="_blank" rel="noopener noreferrer" referrerpolicy="no-referrer"#', $page->getContent());

        $this->post(route('staff.bookings.meeting-link.remove', $booking->reference))->assertRedirect()->assertSessionHas('status');
        $this->assertSame(0, DB::table('booking_meeting_links')->count());
        $this->get(route('staff.bookings.show', $booking->reference))->assertSee('إزالة رابط الجلسة')->assertDontSee('SECRETTOKEN', false);
    }

    public function test_a_refused_link_is_never_flashed_back_or_logged(): void
    {
        Log::spy();
        $booking = $this->booking();
        $bad = 'http://meet.example.test/room?pwd=SECRETTOKEN';

        $this->actingAs($this->admin)->from(route('staff.bookings.show', $booking->reference))
            ->post(route('staff.bookings.meeting-link', $booking->reference), ['meeting_url' => $bad])
            ->assertRedirect(route('staff.bookings.show', $booking->reference))->assertSessionHasErrors('booking');

        $this->assertStringNotContainsString('SECRETTOKEN', json_encode(session()->all()));
        $this->assertNull(session()->getOldInput('meeting_url'));
        // The page the redirect leads to, rendered in the same session as the refusal.
        $page = $this->from(route('staff.bookings.show', $booking->reference))->followingRedirects()
            ->post(route('staff.bookings.meeting-link', $booking->reference), ['meeting_url' => $bad]);
        $page->assertOk()->assertSee((new BookingRefused('link'))->getMessage())->assertDontSee('SECRETTOKEN', false);
        $this->assertDoesNotMatchRegularExpression('#name="meeting_url"[^>]*value=#', $page->getContent());
        Log::shouldNotHaveReceived('error');
        Log::shouldNotHaveReceived('warning');
        $this->assertSame(0, DB::table('booking_meeting_links')->count());
    }

    public function test_only_an_administrator_reaches_the_link_actions(): void
    {
        $booking = $this->booking();

        foreach ([$this->provider->user, User::factory()->create(), $this->owner] as $user) {
            $response = $this->actingAs($user)->post(route('staff.bookings.meeting-link', $booking->reference), ['meeting_url' => self::URL]);
            $this->assertContains($response->getStatusCode(), [302, 403]);
            $this->assertNotSame(route('staff.bookings.show', $booking->reference), $response->headers->get('Location'));
        }
        $this->assertSame(0, DB::table('booking_meeting_links')->count());
    }

    public function test_the_list_marks_and_filters_confirmed_remote_bookings_without_a_link(): void
    {
        $without = $this->booking();
        $with = $this->linked();
        $this->booking(['status' => 'cancelled']);

        $page = $this->actingAs($this->admin)->get(route('staff.bookings.index', ['needs' => 'link']))->assertOk()->assertSee('دون رابط جلسة');
        $page->assertSee($without->reference)->assertDontSee($with->reference);
        $this->assertStringNotContainsString('SECRETTOKEN', $this->get(route('staff.bookings.index'))->getContent());
    }

    // --- The assigned provider (owner control 1) ----------------------------------------------

    public function test_the_assigned_provider_sees_the_join_button_among_upcoming_sessions(): void
    {
        $this->linked();

        $page = $this->providerPage();
        $this->assertJoinButton($page);
        $this->assertNotCached($page);
    }

    public function test_the_provider_sees_that_the_link_is_being_prepared(): void
    {
        $this->booking();

        $this->providerPage()->assertSee('رابط الجلسة قيد التجهيز')->assertDontSee('انضم إلى الجلسة');
    }

    public function test_no_other_provider_and_no_unassigned_capacity_holder_sees_the_link(): void
    {
        $this->linked(['assigned_at' => null]);
        $this->assertNoLink($this->providerPage());

        $other = $this->provider();
        $this->linked(['reserved_provider_id' => $other->id], '2026-12-07 09:00:00');
        $this->assertNoLink($this->providerPage());
        $this->assertJoinButton($this->providerPage($other->user));
    }

    public function test_the_previous_provider_loses_the_link_on_reassignment(): void
    {
        $booking = $this->linked();
        $other = $this->provider();
        app(AvailabilityService::class)->createRule($this->admin, $other, [
            'weekday' => 1, 'start_time' => '09:00', 'end_time' => '16:00', 'delivery_method' => 'remote', 'effective_from' => '2026-12-01',
        ]);

        app(BookingAdmin::class)->assign($this->admin, $booking->id, $other->id);

        $this->assertNoLink($this->providerPage());
        $this->assertNoLink($this->providerPage($other->user));
    }

    // --- The beneficiary who owns the booking (owner control 2) -------------------------------

    public function test_the_owner_sees_the_join_button_in_both_pages(): void
    {
        $this->linked();

        foreach ($this->ownerPages() as $page) {
            $this->assertJoinButton($page);
            $this->assertNotCached($page);
        }
    }

    public function test_the_owner_sees_that_the_link_is_being_prepared_before_it_is_set(): void
    {
        $this->booking(['assigned_at' => null]);

        foreach ($this->ownerPages() as $page) {
            $page->assertSee('رابط الجلسة قيد التجهيز')->assertDontSee('انضم إلى الجلسة');
        }
    }

    public function test_no_other_beneficiary_or_companion_gains_access(): void
    {
        $this->linked();
        $stranger = User::factory()->patient()->create();
        $companion = User::factory()->companion($this->owner)->create();

        foreach ([$stranger, $companion] as $user) {
            foreach ($this->ownerPages($user) as $page) {
                $this->assertNoLink($page);
            }
        }
    }

    // --- Hidden when the booking no longer accepts a link (owner control 3) -------------------

    public function test_the_link_is_hidden_after_the_end_of_the_session(): void
    {
        $this->linked();
        $this->travelTo(CarbonImmutable::parse('2026-12-07 07:59:00', 'UTC'));
        $this->assertJoinButton($this->providerPage());

        $this->travelTo(CarbonImmutable::parse('2026-12-07 08:00:00', 'UTC'));
        $this->assertNoLink($this->providerPage());
        foreach ($this->ownerPages() as $page) {
            $this->assertNoLink($page);
        }
    }

    public function test_the_link_is_hidden_after_an_administrative_closure_or_a_cancellation(): void
    {
        $closed = $this->linked();
        $cancelled = $this->linked([], '2026-12-08 07:00:00');
        $this->travelTo(CarbonImmutable::parse('2026-12-07 07:10:00', 'UTC'));
        app(BookingAdmin::class)->close($this->admin, $closed->id, true);
        app(BookingAdmin::class)->cancel($this->admin, $cancelled->id, 'طلب المستفيد عبر واتساب', exception: true);

        $this->assertNoLink($this->providerPage());
        foreach ($this->ownerPages() as $page) {
            $this->assertNoLink($page);
        }
    }

    public function test_the_link_is_hidden_from_a_provider_who_lost_their_role(): void
    {
        $this->linked();
        $this->provider->user->forceFill(['role' => UserRole::Patient])->save();

        $page = $this->actingAs($this->provider->user)->get(route('portal'));
        $this->assertNoLink($page);
    }

    // --- Provider eligibility (review finding M-1) --------------------------------------------

    private function revokeEligibility(): void
    {
        app(ProviderManager::class)->revoke($this->admin, $this->service, $this->provider, 'انتهى تكليف المرشد بهذه الخدمة');
    }

    public function test_a_provider_no_longer_eligible_keeps_the_booking_but_never_receives_the_link(): void
    {
        $booking = $this->linked();
        $this->revokeEligibility();

        $page = $this->providerPage()->assertSee($booking->reference)->assertDontSee('رابط الجلسة قيد التجهيز');
        $this->assertNoLink($page);
        $this->assertNotCached($page);
        $this->assertSame(1, DB::table('booking_meeting_links')->count(), 'Losing eligibility never deletes the link.');
        foreach ($this->ownerPages() as $page) {
            $this->assertJoinButton($page);
        }
    }

    public function test_the_link_returns_when_eligibility_is_restored(): void
    {
        $this->linked();
        $this->revokeEligibility();
        $this->assertNoLink($this->providerPage());

        app(ProviderManager::class)->grant($this->admin, $this->service, $this->provider);

        $this->assertJoinButton($this->providerPage());
    }

    public function test_a_suspended_provider_who_keeps_the_role_never_receives_the_link(): void
    {
        $this->linked();
        $this->provider->user->forceFill(['status' => AccountStatus::Suspended])->save();

        $response = $this->actingAs($this->provider->user)->get(route('staff.dashboard'));

        $this->assertNoLink($response);
        $this->assertGuest();
    }

    public function test_an_operational_change_to_the_service_does_not_withdraw_the_link(): void
    {
        $this->linked();
        app(ServiceManager::class)->deactivate($this->admin, $this->service, 'إيقاف مؤقت للخدمة الجديدة');

        $this->assertJoinButton($this->providerPage());
    }

    // --- A link that can no longer be decrypted (review finding L-1) ---------------------------

    public function test_an_unreadable_link_keeps_every_page_working_and_reveals_nothing(): void
    {
        $booking = $this->linked();
        $foreign = (new Encrypter(Encrypter::generateKey(config('app.cipher')), config('app.cipher')))->encryptString(self::URL);
        DB::table('booking_meeting_links')->update(['url' => $foreign]);
        Log::spy();

        $pages = [$this->providerPage()->assertSee('رابط الجلسة قيد التجهيز'), ...$this->ownerPages()];
        $pages[] = $this->actingAs($this->admin)->get(route('staff.bookings.show', $booking->reference))->assertOk()
            ->assertSee('تعذّرت قراءة الرابط')->assertSee('أدخل الرابط من جديد أو أزله')->assertSee('استبدل الرابط');
        foreach ($pages as $page) {
            $this->assertNoLink($page);
            $this->assertStringNotContainsString(substr($foreign, 0, 24), $page->getContent());
        }

        Log::shouldHaveReceived('warning')->withArgs(fn (string $message, array $context = []) => $message === 'Meeting link: the stored link could not be decrypted.'
            && array_keys($context) === ['link_id', 'booking_id'] && ! str_contains(json_encode($context), 'SECRETTOKEN'));
        $this->assertSame($foreign, DB::table('booking_meeting_links')->value('url'), 'Nothing is deleted or rewritten on reading.');
    }

    /** Re-encrypt one booking's link with another key, as after an APP_KEY change. Returns the stored value. */
    private function makeUnreadable(Booking $booking): string
    {
        $cipher = config('app.cipher');
        $foreign = (new Encrypter(Encrypter::generateKey($cipher), $cipher))->encryptString(self::URL);
        DB::table('booking_meeting_links')->where('booking_id', $booking->id)->update(['url' => $foreign]);

        return $foreign;
    }

    /** Nothing of the stored value, of its JSON payload or of the link may reach a page. */
    private function assertNothingOfTheLink(TestResponse $page, string $foreign): void
    {
        $content = $page->getContent();
        $this->assertStringNotContainsString('SECRETTOKEN', $content);
        $this->assertStringNotContainsString($foreign, $content);
        $payload = json_decode(base64_decode($foreign), true);
        foreach (['iv', 'value', 'mac'] as $part) {
            $this->assertStringNotContainsString((string) $payload[$part], $content, $part);
        }
        $this->assertStringNotContainsString((string) config('app.key'), $content);
    }

    /** @return array<int, array<string, mixed>> */
    private function bookingRows(): array
    {
        return DB::table('bookings')->orderBy('id')->get(['id', 'status', 'reserved_provider_id', 'assigned_at', 'user_id', 'starts_at', 'ends_at'])
            ->map(fn (object $row) => (array) $row)->all();
    }

    public function test_an_unreadable_link_leaves_the_other_bookings_and_every_booking_row_untouched(): void
    {
        $broken = $this->linked();
        $readable = $this->booking([], '2026-12-07 09:00:00');
        app(BookingAdmin::class)->setMeetingLink($this->admin, $readable->id, 'https://meet.example.test/room-42?pwd=OTHERTOKEN');
        $before = $this->bookingRows();
        $foreign = $this->makeUnreadable($broken);

        $pages = [$this->providerPage(), ...$this->ownerPages()];
        foreach ($pages as $page) {
            $this->assertMatchesRegularExpression('#<a [^>]*href="https://meet\.example\.test/room-42\?pwd=OTHERTOKEN" target="_blank" rel="noopener noreferrer" referrerpolicy="no-referrer">انضم إلى الجلسة</a>#u', $page->getContent());
            $this->assertSame(1, substr_count($page->getContent(), 'انضم إلى الجلسة'), 'Only the readable link is offered.');
            $page->assertSee('رابط الجلسة قيد التجهيز');
            $this->assertNothingOfTheLink($page, $foreign);
        }

        $this->assertSame($before, $this->bookingRows(), 'Status, assignment and ownership are unchanged.');
        $this->assertSame(2, DB::table('booking_meeting_links')->count());
        $this->assertSame($foreign, DB::table('booking_meeting_links')->where('booking_id', $broken->id)->value('url'));
    }

    public function test_an_unreadable_link_gives_no_one_else_access(): void
    {
        $booking = $this->linked();
        $foreign = $this->makeUnreadable($booking);
        $other = $this->provider();

        $pages = [$this->providerPage($other->user)];
        foreach ([User::factory()->patient()->create(), User::factory()->companion($this->owner)->create()] as $user) {
            array_push($pages, ...$this->ownerPages($user));
        }
        foreach ($pages as $page) {
            $this->assertNoLink($page);
            $page->assertDontSee($booking->reference);
            $this->assertNothingOfTheLink($page, $foreign);
        }
        $this->assertNotSame(200, $this->actingAs($this->provider->user)->post(route('staff.bookings.meeting-link', $booking->reference), ['meeting_url' => self::URL])->getStatusCode());
        $this->assertSame($foreign, DB::table('booking_meeting_links')->value('url'));

        auth()->logout();
        $this->get(route('staff.bookings.show', $booking->reference))->assertRedirect(route('staff.login'));
    }

    public function test_the_administrator_recovers_an_unreadable_link_from_the_booking_page(): void
    {
        $booking = $this->linked();
        $foreign = $this->makeUnreadable($booking);
        Log::spy();
        $recovered = 'https://meet.example.test/room-88?pwd=RECOVEREDTOKEN';

        $this->actingAs($this->admin)->post(route('staff.bookings.meeting-link', $booking->reference), ['meeting_url' => $recovered])
            ->assertRedirect(route('staff.bookings.show', $booking->reference))->assertSessionHas('status')->assertSessionHasNoErrors();

        $this->assertSame(1, DB::table('booking_meeting_links')->count());
        $this->assertSame($recovered, $booking->fresh()->meetingLink->readableUrl());
        $admin = $this->get(route('staff.bookings.show', $booking->reference))->assertSee('الرابط جاهز')->assertDontSee('تعذّرت قراءة الرابط');
        $this->assertStringContainsString('RECOVEREDTOKEN', $admin->getContent());
        foreach ([$this->providerPage(), ...$this->ownerPages()] as $page) {
            $this->assertMatchesRegularExpression('#<a [^>]*href="https://meet\.example\.test/room-88\?pwd=RECOVEREDTOKEN" target="_blank" rel="noopener noreferrer" referrerpolicy="no-referrer">انضم إلى الجلسة</a>#u', $page->getContent());
        }

        $actions = DB::table('audit_logs')->where('subject_type', 'booking')->where('subject_id', $booking->id)->orderBy('id')->pluck('action')->all();
        $this->assertSame(['booking.meeting_link_set', 'booking.meeting_link_replaced'], $actions);
        $payload = json_decode(base64_decode($foreign), true);
        foreach (['audit_logs', 'booking_events'] as $table) {
            $rows = json_encode(DB::table($table)->get());
            foreach (['SECRETTOKEN', 'RECOVEREDTOKEN', $payload['value'], $payload['iv'], (string) config('app.key')] as $secret) {
                $this->assertStringNotContainsString($secret, $rows, $table);
            }
        }
        Log::shouldNotHaveReceived('error');
        Log::shouldHaveReceived('warning')->withArgs(fn (string $message, array $context = []) => array_keys($context) === ['link_id', 'booking_id']
            && ! str_contains(json_encode($context), $payload['value']));
    }

    // --- The meeting link is never flashed back (review finding L-2) ---------------------------

    public function test_the_meeting_link_is_never_flashed_back_after_a_validation_error(): void
    {
        Route::middleware('web')->post('/_test/meeting-link-flash', fn (Request $request) => $request->validate(['other' => 'required|integer']));

        $this->from('/')->post('/_test/meeting-link-flash', ['meeting_url' => self::URL, 'other' => 'x'])->assertSessionHasErrors('other');

        $this->assertSame('x', session()->getOldInput('other'), 'Other input is flashed back as usual.');
        $this->assertNull(session()->getOldInput('meeting_url'));
        $this->assertStringNotContainsString('SECRETTOKEN', json_encode(session()->all()));
    }

    // --- L-2 final verification: what a submission leaves behind ---------------------------------

    private const SECRETS = ['SECRETTOKEN', 'SECRETPASS', 'REJECTEDTOKEN', 'RULETOKEN', 'demo-user'];

    /** Nothing typed into the link field may remain in the session: no old input, no flash, no error text. */
    private function assertSessionHoldsNoLink(): void
    {
        $this->assertNull(session()->getOldInput('meeting_url'));
        $this->assertFalse(session()->has('_old_input'), 'No input at all is flashed back for the link form.');
        $session = json_encode(session()->all(), JSON_UNESCAPED_UNICODE);
        foreach (self::SECRETS as $secret) {
            $this->assertStringNotContainsString($secret, $session, $secret);
        }
    }

    /** The redirected page shows the refusal but never the rejected value, and the field stays empty. */
    private function assertPageHoldsNo(TestResponse $page, array $secrets): void
    {
        $content = $page->getContent();
        foreach ($secrets as $secret) {
            $this->assertStringNotContainsString($secret, $content, $secret);
        }
        $this->assertMatchesRegularExpression('#<input id="meeting_url" name="meeting_url"[^>]*>#', $content);
        preg_match('#<input id="meeting_url" name="meeting_url"[^>]*>#', $content, $field);
        $this->assertStringNotContainsString('value=', $field[0], 'The link field is never filled from the session.');
    }

    /** @return array<string, array{0: mixed}> */
    public static function rejectedLinks(): array
    {
        return [
            'plain http' => ['http://meet.example.test/room?pwd=SECRETTOKEN'],
            'embedded credentials' => ['https://demo-user:SECRETPASS@meet.example.test/room?pwd=SECRETTOKEN'],
            'credentials without a password' => ['https://demo-user@meet.example.test/room?pwd=SECRETTOKEN'],
            'markup in the path' => ['https://meet.example.test/<script>SECRETTOKEN</script>'],
            'script scheme' => ["javascript:alert('SECRETTOKEN')"],
            'inner space' => ['https://meet.example.test/room pwd=SECRETTOKEN'],
            'not a link' => ['SECRETTOKEN'],
            'an array' => [['https://meet.example.test/room?pwd=SECRETTOKEN']],
        ];
    }

    #[DataProvider('rejectedLinks')]
    public function test_a_rejected_link_leaves_nothing_in_the_session_the_page_or_the_logs(mixed $submitted): void
    {
        Log::spy();
        $booking = $this->booking();
        $show = route('staff.bookings.show', $booking->reference);
        $audit = DB::table('audit_logs')->count();

        $this->actingAs($this->admin)->from($show)->post(route('staff.bookings.meeting-link', $booking->reference), ['meeting_url' => $submitted])
            ->assertRedirect($show)->assertSessionHasErrors(['booking' => (new BookingRefused('link'))->getMessage()]);

        $this->assertSessionHoldsNoLink();
        // The page the redirect leads to, as the browser renders it: the refusal, never the value.
        $page = $this->from($show)->followingRedirects()->post(route('staff.bookings.meeting-link', $booking->reference), ['meeting_url' => $submitted]);
        $this->assertPageHoldsNo($page->assertOk()->assertSee((new BookingRefused('link'))->getMessage()), self::SECRETS);
        $this->assertSame(0, DB::table('booking_meeting_links')->count());
        $this->assertSame($audit, DB::table('audit_logs')->count());
        Log::shouldNotHaveReceived('error');
        Log::shouldNotHaveReceived('warning');
    }

    public function test_a_rejected_replacement_keeps_the_stored_link_and_shows_only_that(): void
    {
        $booking = $this->booking();
        $show = route('staff.bookings.show', $booking->reference);
        $stored = 'https://meet.example.test/room-41?pwd=STOREDTOKEN';
        app(BookingAdmin::class)->setMeetingLink($this->admin, $booking->id, $stored);

        $this->actingAs($this->admin)->from($show)->post(route('staff.bookings.meeting-link', $booking->reference), ['meeting_url' => 'https://demo-user:SECRETPASS@meet.example.test/x?pwd=REJECTEDTOKEN'])
            ->assertRedirect($show)->assertSessionHasErrors('booking');

        $this->assertSessionHoldsNoLink();
        $this->assertSame($stored, $booking->fresh()->meetingLink->readableUrl());
        $page = $this->from($show)->followingRedirects()->post(route('staff.bookings.meeting-link', $booking->reference), ['meeting_url' => 'https://demo-user:SECRETPASS@meet.example.test/x?pwd=REJECTEDTOKEN'])
            ->assertOk()->assertSee((new BookingRefused('link'))->getMessage())->assertSee('الرابط جاهز');
        $this->assertStringContainsString('STOREDTOKEN', $page->getContent(), 'The administrator still sees the stored link.');
        $this->assertPageHoldsNo($page, ['REJECTEDTOKEN', 'SECRETPASS', 'demo-user']);
        $this->assertSame(['booking.meeting_link_set'], DB::table('audit_logs')->where('subject_type', 'booking')->pluck('action')->all());
    }

    public function test_a_valid_link_refused_by_a_business_rule_is_not_kept_either(): void
    {
        $url = 'https://meet.example.test/room-9?pwd=RULETOKEN';
        $cancelled = $this->booking(['status' => 'cancelled']);
        $otherKind = $this->booking(['is_demo' => true], '2026-12-07 09:00:00');
        $ended = $this->booking([], '2026-12-06 04:00:00');

        // A cancelled booking is refused first as not confirmed (BookingAdmin::confirmed), before linkable().
        foreach ([[$cancelled, 'status'], [$otherKind, 'kind'], [$ended, 'link_closed']] as [$booking, $reason]) {
            $show = route('staff.bookings.show', $booking->reference);
            $this->actingAs($this->admin)->from($show)->post(route('staff.bookings.meeting-link', $booking->reference), ['meeting_url' => $url])
                ->assertRedirect($show)->assertSessionHasErrors(['booking' => (new BookingRefused($reason))->getMessage()]);
            $this->assertSessionHoldsNoLink();
            $page = $this->from($show)->followingRedirects()->post(route('staff.bookings.meeting-link', $booking->reference), ['meeting_url' => $url])
                ->assertOk()->assertSee((new BookingRefused($reason))->getMessage());
            $this->assertStringNotContainsString('RULETOKEN', $page->getContent());
        }
        $this->assertSame(0, DB::table('booking_meeting_links')->count());
    }

    public function test_an_unauthorized_submission_changes_nothing_and_keeps_nothing(): void
    {
        $booking = $this->booking();
        $stored = 'https://meet.example.test/room-41?pwd=STOREDTOKEN';
        app(BookingAdmin::class)->setMeetingLink($this->admin, $booking->id, $stored);
        $target = route('staff.bookings.meeting-link', $booking->reference);
        $submitted = ['meeting_url' => 'https://meet.example.test/room-66?pwd=REJECTEDTOKEN'];

        foreach ([$this->provider->user, $this->owner, User::factory()->role(UserRole::Medical)->create()] as $user) {
            $response = $this->actingAs($user)->post($target, $submitted);
            $this->assertContains($response->getStatusCode(), [302, 403]);
            $this->assertStringNotContainsString('REJECTEDTOKEN', $response->getContent());
            $this->assertSessionHoldsNoLink();
            session()->flush();
        }
        auth()->logout();
        $this->post($target, $submitted)->assertRedirect(route('staff.login'));
        $this->assertSessionHoldsNoLink();

        $this->assertSame($stored, $booking->fresh()->meetingLink->readableUrl());
        $this->assertSame(['booking.meeting_link_set'], DB::table('audit_logs')->where('subject_type', 'booking')->pluck('action')->all());
    }

    public function test_a_successful_submission_flashes_only_the_confirmation(): void
    {
        $booking = $this->booking();

        $this->actingAs($this->admin)->post(route('staff.bookings.meeting-link', $booking->reference), ['meeting_url' => self::URL])
            ->assertRedirect(route('staff.bookings.show', $booking->reference))->assertSessionHas('status')->assertSessionHasNoErrors();

        $this->assertSessionHoldsNoLink();
        $this->assertSame(self::URL, $booking->fresh()->meetingLink->readableUrl());
    }

    public function test_other_booking_forms_still_keep_their_input_after_a_refusal(): void
    {
        $booking = $this->booking();
        $show = route('staff.bookings.show', $booking->reference);

        $this->actingAs($this->admin)->from($show)->post(route('staff.bookings.reschedule', $booking->reference), ['starts_at' => 'tomorrow', 'keep' => '1'])
            ->assertRedirect($show)->assertSessionHasErrors('booking');

        $this->assertSame('tomorrow', session()->getOldInput('starts_at'), 'keepInput stays the default for every other action.');
        $this->assertSame('1', session()->getOldInput('keep'));
    }

    // --- L-3: an unexpected failure while the link is being saved --------------------------------

    private const FAILING_URL = 'https://l3f1-host.example.test/room-77?user=demo-user&pwd=SECRETTOKEN';

    private const STORED_URL = 'https://meet.example.test/room-41?pwd=STOREDTOKEN';

    /** @var list<string> Ciphertext the failing save had already produced, or that was stored before. */
    private array $ciphertexts = [];

    /** Whether the injected failure is still active; false lets the same request path recover. */
    private bool $failing = true;

    /**
     * Set the runtime of one case and check that it is in effect: debug mode, whether PHP
     * records arguments in traces, and no truncation of string arguments, so the protection
     * never depends on PHP cutting the link short. Restored after the test.
     */
    private function runtime(bool $debug, bool $ignoreArgs): void
    {
        config(['app.debug' => $debug]);
        foreach (['zend.exception_ignore_args' => $ignoreArgs ? '1' : '0', 'zend.exception_string_param_max_len' => '1000000'] as $name => $value) {
            $previous = ini_set($name, $value);
            $this->assertNotFalse($previous, $name.' can be set for this test.');
            $this->beforeApplicationDestroyed(fn () => ini_set($name, $previous));
        }
        $this->assertSame($debug, config('app.debug'));
        $this->assertSame($ignoreArgs ? '1' : '0', ini_get('zend.exception_ignore_args'));
        $this->assertSame('1000000', ini_get('zend.exception_string_param_max_len'));
    }

    /**
     * Send every log record to an in-memory handler that keeps the framework's own formatter,
     * so the assertions read exactly the text a log file would receive, stack trace included.
     */
    private function captureLogs(): TestHandler
    {
        config(['logging.default' => 'l3_capture', 'logging.channels.l3_capture' => ['driver' => 'monolog', 'handler' => TestHandler::class]]);
        Log::forgetChannel('l3_capture');
        $handler = Log::channel('l3_capture')->getLogger()->getHandlers()[0];
        $this->assertInstanceOf(TestHandler::class, $handler);

        return $handler;
    }

    /**
     * Make the real save path fail with an exception the application does not expect: inside
     * the encryption, where Laravel holds the plain link, or while persisting, after it was
     * encrypted. The exception is built when thrown, so its trace runs through the real path.
     */
    private function failWhile(string $stage): void
    {
        if ($stage === 'persisting') {
            BookingMeetingLink::saving(function (BookingMeetingLink $link): void {
                if ($this->failing) {
                    $this->ciphertexts[] = (string) $link->getAttributes()['url'];

                    throw new LogicException('Synthetic L-3 failure.');
                }
            });

            return;
        }
        $real = app('encrypter');
        $encrypter = Mockery::mock(Encrypter::class);
        $encrypter->shouldReceive('encrypt')->andReturnUsing(fn (mixed $value, bool $serialize = true): string => $this->failing
            ? throw new EncryptException('Synthetic L-3 failure.')
            : $real->encrypt($value, $serialize));
        $encrypter->shouldReceive('decrypt')->andReturnUsing(fn (string $payload, bool $unserialize = true): mixed => $real->decrypt($payload, $unserialize));
        Model::encryptUsing($encrypter);
        $this->beforeApplicationDestroyed(fn () => Model::encryptUsing(null));
    }

    /** No form of the link, its ciphertext or the application key. */
    private function assertHoldsNoSecret(string $text, string $where): void
    {
        $key = (string) config('app.key');
        $forbidden = [
            'SECRETTOKEN', 'STOREDTOKEN', 'OTHERTOKEN', 'demo-user', 'l3f1-host', 'room-77', 'https://l3f1', urlencode(self::FAILING_URL),
            $key, str_replace('base64:', '', $key), ...$this->ciphertexts,
        ];
        foreach ($forbidden as $value) {
            $this->assertStringNotContainsString($value, $text, $where.' holds a forbidden value.');
        }
    }

    /**
     * Whether a frame belongs to the test client, above the HTTP kernel where a real request
     * enters: Laravel's testing concerns, the test class itself and PHPUnit. Only such frames
     * are left out of the inspection, and each one is checked.
     */
    private function isTestClientFrame(string $file, ?string $class): bool
    {
        $file = str_replace(DIRECTORY_SEPARATOR, '/', $file);
        $base = str_replace(DIRECTORY_SEPARATOR, '/', base_path()).'/';
        foreach (['vendor/laravel/framework/src/Illuminate/Foundation/Testing/', 'tests/', 'vendor/phpunit/', 'vendor/bin/phpunit'] as $prefix) {
            if (str_starts_with($file, $base.$prefix)) {
                return true;
            }
        }

        return $file === '' && $class !== null && (str_starts_with($class, 'PHPUnit'.chr(92)) || str_starts_with($class, 'Tests'.chr(92)) || str_starts_with($class, 'Illuminate'.chr(92).'Foundation'.chr(92).'Testing'.chr(92)));
    }

    /**
     * The formatted record as production would write it: every exception block it holds (the
     * reported one and each "[previous exception]"), each trace up to the HTTP kernel frame.
     * The frames left out belong to the test client (post(), call()), whose arguments hold the
     * submitted body by design; each one is checked to be a test-client frame.
     */
    private function requestPart(string $formatted): string
    {
        $kept = [];
        $inClient = false;
        $kernels = 0;
        foreach (explode("\n", $formatted) as $line) {
            $isFrame = preg_match('/^#\d+ /', $line) === 1;
            if (! $isFrame) {
                $inClient = false;
            }
            if ($inClient) {
                $this->assertMatchesRegularExpression('/^#\d+ (\{main\}|(?<file>[^(]+)\(\d+\)|\[internal function\])/', $line);
                preg_match('/^#\d+ (?<file>[^(]+)\(\d+\)/', $line, $match);
                if (isset($match['file'])) {
                    $this->assertTrue($this->isTestClientFrame($match['file'], null), 'Only test-client frames are left out: '.$match['file']);
                }

                continue;
            }
            $kept[] = $line;
            if ($isFrame && str_contains($line, 'Illuminate/Foundation/Http/Kernel->handle(')) {
                $inClient = true;
                $kernels++;
            }
        }
        $this->assertGreaterThan(0, $kernels, 'The trace reaches the HTTP kernel.');
        $this->assertSame($kernels, substr_count($formatted, '[stacktrace]'), 'Every exception block reaches the kernel.');

        return implode("\n", $kept);
    }

    /**
     * Every string the reported exception and each exception it chains carry: messages and
     * frame arguments up to the HTTP kernel. The frames left out are checked to belong to the
     * test client, and no exception may be kept as a frame argument.
     *
     * @return list<string>
     */
    private function chainStrings(Throwable $reported): array
    {
        $strings = [];
        $chain = [];
        for ($exception = $reported; $exception !== null; $exception = $exception->getPrevious()) {
            $chain[] = $exception;
        }
        foreach ($chain as $exception) {
            $strings[] = $exception->getMessage();
            $trace = $exception->getTrace();
            $kernel = null;
            foreach ($trace as $index => $frame) {
                if (($frame['class'] ?? null) === HttpKernel::class && $frame['function'] === 'handle') {
                    $kernel = $index;
                    break;
                }
            }
            $this->assertNotNull($kernel, 'The trace reaches the HTTP kernel.');
            foreach (array_slice($trace, $kernel + 1) as $frame) {
                $this->assertTrue($this->isTestClientFrame($frame['file'] ?? '', $frame['class'] ?? null), 'Only test-client frames are left out.');
            }
            $frames = array_slice($trace, 0, $kernel + 1);
            array_walk_recursive($frames, function (mixed $value) use (&$strings, $chain): void {
                // An exception may appear as an argument only if it is itself part of the inspected
                // chain (Laravel's view engine passes the one it wraps as ViewException's previous).
                if ($value instanceof Throwable) {
                    $this->assertContains($value, $chain, 'No exception outside the inspected chain is kept as a frame argument.');
                }
                if (is_string($value)) {
                    $strings[] = $value;
                }
            });
        }

        return $strings;
    }

    /** No frame of the reported exception, or of any exception it chains, holds the link or an exception. */
    private function assertChainHoldsNoSecret(Throwable $reported): void
    {
        foreach ($this->chainStrings($reported) as $value) {
            $this->assertHoldsNoSecret($value, 'An exception message or stack frame');
        }
    }

    /** @return array<string, array{0: bool, 1: bool, 2: string, 3: bool}> */
    public static function l3f1Cases(): array
    {
        $cases = [];
        foreach (['C1' => [false, false], 'C2' => [false, true], 'C3' => [true, false], 'C4' => [true, true]] as $name => [$debug, $ignoreArgs]) {
            foreach (['encrypting', 'persisting'] as $stage) {
                foreach (['initial link' => false, 'replacement' => true] as $kind => $replace) {
                    $cases[sprintf('%s debug %s, args %s, %s, %s', $name, $debug ? 'on' : 'off', $ignoreArgs ? 'ignored' : 'recorded', $stage, $kind)] = [$debug, $ignoreArgs, $stage, $replace];
                }
            }
        }

        return $cases;
    }

    #[DataProvider('l3f1Cases')]
    public function test_an_unexpected_failure_while_storing_the_link_leaks_nothing_and_changes_nothing(bool $debug, bool $ignoreArgs, string $stage, bool $replace): void
    {
        $booking = $this->booking();
        $other = $this->booking([], '2026-12-07 09:00:00');
        $admin = app(BookingAdmin::class);
        $admin->setMeetingLink($this->admin, $other->id, 'https://meet.example.test/room-50?pwd=OTHERTOKEN');
        if ($replace) {
            $admin->setMeetingLink($this->admin, $booking->id, self::STORED_URL);
        }
        $links = DB::table('booking_meeting_links')->orderBy('id')->get()->map(fn (object $row): array => (array) $row)->all();
        $this->ciphertexts = array_column($links, 'url');
        $audit = DB::table('audit_logs')->count();
        $events = DB::table('booking_events')->count();
        $this->runtime($debug, $ignoreArgs);
        $logs = $this->captureLogs();
        $this->failWhile($stage);
        $target = route('staff.bookings.meeting-link', $booking->reference);

        $html = $this->actingAs($this->admin)->from(route('staff.bookings.show', $booking->reference))->post($target, ['meeting_url' => self::FAILING_URL])->assertStatus(500);
        $json = $this->postJson($target, ['meeting_url' => self::FAILING_URL])->assertStatus(500);

        // A server error, never a refusal or the database-failure message.
        $this->assertFalse(session()->has('errors'));
        $this->assertFalse(session()->has('_old_input'));
        $this->assertHoldsNoSecret(json_encode(session()->all()), 'The session');
        if (! $debug) {
            $this->assertHoldsNoSecret($html->getContent(), 'The HTML error page');
            foreach (['Synthetic L-3 failure', 'LogicException', 'EncryptException', 'MeetingLinkFailure', 'BookingAdmin', 'meeting_url', 'Stack trace'] as $internal) {
                $this->assertStringNotContainsString($internal, $html->getContent());
            }
            $this->assertSame(['message' => 'Server Error'], $json->json(), 'The JSON error is generic.');
        } else {
            // The debug HTML page shows the request body: documented, and why debug stays off in production.
            $this->assertSame($stage === 'encrypting' ? 'Meeting link: the link could not be stored.' : 'Synthetic L-3 failure.', $json->json('message'));
            $this->assertHoldsNoSecret($json->getContent(), 'The JSON debug response');
        }

        // Each request reached the reporting path once, and nothing else was logged.
        $records = $logs->getRecords();
        $this->assertCount(2, $records);
        foreach ($records as $record) {
            $this->assertSame('ERROR', $record->level->getName());
            $this->assertStringContainsString('[stacktrace]', $record->formatted);
            $this->assertStringNotContainsString('[previous exception]', $record->formatted);
            $this->assertHoldsNoSecret($this->requestPart($record->formatted), 'The log record');
            $reported = $record->context['exception'];
            $this->assertNull($reported->getPrevious(), 'Nothing is chained.');
            $this->assertChainHoldsNoSecret($reported);
            if ($stage === 'encrypting') {
                $this->assertInstanceOf(MeetingLinkFailure::class, $reported);
                $this->assertStringNotContainsString('Synthetic L-3 failure', $record->formatted, 'The original message is not copied.');
                $this->assertSame(['operation', 'booking_id', 'link_id', 'cause', 'thrown_at', 'userId', 'exception'], array_keys($record->context));
                $this->assertSame('meeting_link.assign', $record->context['operation']);
                $this->assertSame($booking->id, $record->context['booking_id']);
                $this->assertSame($replace ? (int) collect($links)->firstWhere('booking_id', $booking->id)['id'] : null, $record->context['link_id']);
                $this->assertSame(EncryptException::class, $record->context['cause']);
                $this->assertStringStartsWith('app/Services/Booking/BookingAdmin.php:', $record->context['thrown_at']);
            } else {
                $this->assertInstanceOf(LogicException::class, $reported, 'A persistence failure is outside the boundary and reported as it is.');
                $this->assertSame(['userId', 'exception'], array_keys($record->context));
            }
        }

        // Rolled back: every link as it was, and no audit entry or event.
        $this->assertSame($links, DB::table('booking_meeting_links')->orderBy('id')->get()->map(fn (object $row): array => (array) $row)->all());
        $this->assertSame($audit, DB::table('audit_logs')->count());
        $this->assertSame($events, DB::table('booking_events')->count());
        $this->assertSame($replace ? self::STORED_URL : null, $booking->fresh()->meetingLink?->readableUrl());

        // Once the failure is gone the same path works again, for this booking and the other one.
        $this->failing = false;
        Model::encryptUsing(null);
        $recovered = 'https://meet.example.test/room-88?pwd=RECOVERED';
        $this->post($target, ['meeting_url' => $recovered])->assertRedirect(route('staff.bookings.show', $booking->reference))->assertSessionHas('status');
        $this->assertSame($recovered, $booking->fresh()->meetingLink->readableUrl());
        $this->assertSame($replace ? 'booking.meeting_link_replaced' : 'booking.meeting_link_set', DB::table('audit_logs')->orderByDesc('id')->value('action'));
        $this->assertSame($events + 1, DB::table('booking_events')->count());
        $this->assertSame('https://meet.example.test/room-50?pwd=OTHERTOKEN', $other->fresh()->meetingLink->readableUrl());
        $this->post(route('staff.bookings.meeting-link', $other->reference), ['meeting_url' => 'https://meet.example.test/room-51?pwd=NEXT'])->assertRedirect();
        $this->assertSame('https://meet.example.test/room-51?pwd=NEXT', $other->fresh()->meetingLink->readableUrl());
        $this->assertCount(2, $logs->getRecords(), 'Recovery logs nothing.');
    }

    public function test_with_debug_on_the_html_error_page_reveals_the_request_and_so_production_needs_debug_off(): void
    {
        $this->runtime(true, true);
        $this->captureLogs();
        $this->failWhile('persisting');
        $booking = $this->booking();

        $html = $this->actingAs($this->admin)->post(route('staff.bookings.meeting-link', $booking->reference), ['meeting_url' => self::FAILING_URL])->assertStatus(500);

        // Expected local behaviour of the framework debug page, documented in L-3: it shows the
        // request body. This is why APP_DEBUG=false is a deployment gate, not an option.
        $this->assertStringContainsString('SECRETTOKEN', $html->getContent());
    }

    // --- L3-FU-01: an unexpected failure while the stored link is decrypted ------------------------

    /**
     * Synthetic values made at run time, never written in this file: Laravel's debug page shows
     * the source lines around every frame, test frames included, so a literal could appear there
     * without the application exposing anything. The key is 32 printable bytes (AES-256), so any
     * fragment of it would show in text.
     *
     * @var array{key: string, host: string, token: string, url: string, new_host: string, new_token: string, new_url: string}
     */
    private array $fu01 = [];

    private function makeFu01Values(): void
    {
        $host = 'fu01-'.strtolower(Str::random(12)).'.example.test';
        $token = Str::random(24);
        $newHost = 'fu01-'.strtolower(Str::random(12)).'.example.test';
        $newToken = Str::random(24);
        $this->fu01 = [
            'key' => Str::random(32), 'host' => $host, 'token' => $token, 'url' => 'https://'.$host.'/room?pwd='.$token,
            'new_host' => $newHost, 'new_token' => $newToken, 'new_url' => 'https://'.$newHost.'/room?pwd='.$newToken,
        ];
    }

    /**
     * Laravel's own encrypter with the synthetic key, failing inside decrypt() on demand: after
     * the payload is decoded (the ciphertext is an argument there), or inside the key loop (the
     * key is an argument there). The exception is built where it is thrown, and its message
     * carries synthetic sensitive markers (the link's token and the encrypted value), so that
     * copying it anywhere would be detected. Each thrown exception is kept here, by the test
     * only, to prove where it came from and that the application did not keep it.
     */
    private function failingDecrypter(): Encrypter
    {
        $decrypter = new class($this->fu01['key'], 'AES-256-CBC') extends Encrypter
        {
            public ?string $failAt = null;

            public string $marker = '';

            /** @var list<ErrorException> */
            public array $thrown = [];

            protected function getJsonPayload($payload)
            {
                $decoded = parent::getJsonPayload($payload);
                if ($this->failAt === 'payload') {
                    throw $this->thrown[] = new ErrorException('Synthetic FU-01 failure: '.$this->marker.' '.$decoded['value']);
                }

                return $decoded;
            }

            protected function validMacForKey(#[\SensitiveParameter] $payload, #[\SensitiveParameter] $key)
            {
                if ($this->failAt === 'key') {
                    throw $this->thrown[] = new ErrorException('Synthetic FU-01 failure: '.$this->marker.' '.$payload['value']);
                }

                return parent::validMacForKey($payload, $key);
            }
        };
        $decrypter->marker = $this->fu01['token'];

        return $decrypter;
    }

    /**
     * What must never appear anywhere: the link, its host and token, the replacement link, and
     * the synthetic and application keys in any encoding.
     *
     * @return list<string>
     */
    private function fu01Secrets(): array
    {
        $key = (string) config('app.key');

        return [
            $this->fu01['token'], $this->fu01['host'], $this->fu01['url'], urlencode($this->fu01['url']),
            $this->fu01['new_token'], $this->fu01['new_host'], $this->fu01['new_url'], urlencode($this->fu01['new_url']),
            $this->fu01['key'], base64_encode($this->fu01['key']), bin2hex($this->fu01['key']), substr($this->fu01['key'], 0, 12), substr($this->fu01['key'], -12),
            $key, str_replace('base64:', '', $key),
        ];
    }

    /**
     * The stored ciphertext and each part of its payload (iv, value, mac).
     *
     * @return list<string>
     */
    private function fu01Ciphertext(string $stored): array
    {
        $payload = json_decode(base64_decode($stored), true);

        return [$stored, $payload['iv'], $payload['value'], $payload['mac']];
    }

    private function assertFu01Absent(string $text, array $values, string $where): void
    {
        foreach ($values as $index => $value) {
            $this->assertStringNotContainsString($value, $text, sprintf('%s holds forbidden value #%d.', $where, $index));
        }
    }

    /** @return array<string, array{0: bool, 1: bool, 2: string, 3: string}> */
    public static function fu01Cases(): array
    {
        $cases = [];
        foreach (['C1' => [false, false], 'C2' => [false, true], 'C3' => [true, false], 'C4' => [true, true]] as $name => [$debug, $ignoreArgs]) {
            foreach (['payload', 'key'] as $stage) {
                foreach (['admin page', 'provider dashboard', 'owner dashboard', 'my bookings', 'replacement'] as $entry) {
                    $cases[sprintf('%s debug %s, args %s, %s, %s', $name, $debug ? 'on' : 'off', $ignoreArgs ? 'ignored' : 'recorded', $stage, $entry)] = [$debug, $ignoreArgs, $stage, $entry];
                }
            }
        }

        return $cases;
    }

    #[DataProvider('fu01Cases')]
    public function test_an_unexpected_decryption_failure_leaks_nothing_and_changes_nothing(bool $debug, bool $ignoreArgs, string $stage, string $entry): void
    {
        $this->makeFu01Values();
        $decrypter = $this->failingDecrypter();
        Model::encryptUsing($decrypter);
        $this->beforeApplicationDestroyed(fn () => Model::encryptUsing(null));
        $booking = $this->booking();
        app(BookingAdmin::class)->setMeetingLink($this->admin, $booking->id, $this->fu01['url']);
        $this->assertSame($this->fu01['url'], $booking->fresh()->meetingLink->readableUrl(), 'Stored with the synthetic key, and readable.');
        $rows = DB::table('booking_meeting_links')->orderBy('id')->get()->map(fn (object $row): array => (array) $row)->all();
        $ciphertext = $this->fu01Ciphertext((string) $rows[0]['url']);
        $audit = DB::table('audit_logs')->count();
        $events = DB::table('booking_events')->count();
        $this->runtime($debug, $ignoreArgs);
        $logs = $this->captureLogs();
        $decrypter->failAt = $stage;

        [$user, $method, $target, $data] = match ($entry) {
            'admin page' => [$this->admin, 'get', route('staff.bookings.show', $booking->reference), []],
            'provider dashboard' => [$this->provider->user, 'get', route('staff.dashboard'), []],
            'owner dashboard' => [$this->owner, 'get', route('portal'), []],
            'my bookings' => [$this->owner, 'get', route('portal.bookings'), []],
            'replacement' => [$this->admin, 'post', route('staff.bookings.meeting-link', $booking->reference), ['meeting_url' => $this->fu01['new_url']]],
        };
        $html = $this->actingAs($user)->{$method}($target, $data)->assertStatus(500);
        $json = $this->actingAs($user)->{$method.'Json'}($target, $data)->assertStatus(500);

        $this->assertFu01Absent(json_encode(session()->all()), $this->fu01Secrets(), 'The session (link or key)');
        $this->assertFu01Absent(json_encode(session()->all()), $ciphertext, 'The session (ciphertext)');
        foreach (['HTML' => $html->getContent(), 'JSON' => $json->getContent()] as $kind => $content) {
            $secrets = $this->fu01Secrets();
            if ($debug && $kind === 'HTML' && $entry === 'replacement') {
                // Documented L-3 limitation, not a new finding: the debug page's request inspector
                // shows the submitted body, here the new link. Everything else is still checked.
                $this->assertStringContainsString($this->fu01['new_token'], $content);
                $secrets = array_values(array_diff($secrets, [$this->fu01['new_token'], $this->fu01['new_host'], $this->fu01['new_url'], urlencode($this->fu01['new_url'])]));
            }
            $this->assertFu01Absent($content, $secrets, "The $kind error response (link or key)");
            $this->assertFu01Absent($content, $ciphertext, "The $kind error response (ciphertext)");
        }
        foreach (['HTML' => $html->getContent(), 'JSON' => $json->getContent()] as $kind => $content) {
            $this->assertStringNotContainsString('Synthetic FU-01 failure', $content, "The $kind error response holds the original message.");
        }
        if ($debug) {
            $this->assertStringContainsString('Meeting link: the stored link could not be read.', (string) $json->json('message'));
        } else {
            $this->assertSame(['message' => 'Server Error'], $json->json(), 'The JSON error is generic.');
        }

        // Each request failed once inside the real decryption path, under readableUrl().
        $this->assertCount(2, $decrypter->thrown);
        foreach ($decrypter->thrown as $original) {
            $functions = array_map(fn (array $frame): string => ($frame['class'] ?? '').'::'.$frame['function'], $original->getTrace());
            $this->assertContains(Encrypter::class.'::decrypt', $functions, 'The injected failure came from Encrypter::decrypt().');
            $this->assertContains(BookingMeetingLink::class.'::readableUrl', $functions, 'The injected failure came under BookingMeetingLink::readableUrl().');
        }

        // Each request reported once: a sanitized MeetingLinkFailure, built in readableUrl(), with
        // nothing chained below it, and nothing of the original kept anywhere in the chain.
        $link = $booking->fresh()->meetingLink;
        $records = $logs->getRecords();
        $this->assertCount(2, $records);
        foreach ($records as $record) {
            $this->assertSame('ERROR', $record->level->getName());
            $chainMembers = [];
            for ($exception = $record->context['exception']; $exception !== null; $exception = $exception->getPrevious()) {
                $chainMembers[] = $exception;
            }
            foreach ($chainMembers as $member) {
                foreach ($decrypter->thrown as $original) {
                    $this->assertNotSame($original, $member, 'The original exception is kept in the chain.');
                }
                $this->assertNotSame(ErrorException::class, $member::class, 'The original exception class is kept in the chain.');
                $this->assertStringNotContainsString('Synthetic FU-01 failure', $member->getMessage());
            }
            $failure = array_pop($chainMembers);
            $this->assertInstanceOf(MeetingLinkFailure::class, $failure, 'The innermost exception is the sanitized failure.');
            $this->assertNull($failure->getPrevious());
            $this->assertSame('Meeting link: the stored link could not be read.', $failure->getMessage());
            $this->assertSame([BookingMeetingLink::class, 'readableUrl'], [$failure->getTrace()[0]['class'] ?? null, $failure->getTrace()[0]['function']], 'Built in readableUrl().');
            $context = $failure->context();
            $this->assertStringStartsWith('app/Models/BookingMeetingLink.php:', (string) $context['thrown_at']);
            $this->assertSame(['operation' => 'meeting_link.read', 'booking_id' => $booking->id, 'link_id' => $link->id, 'cause' => ErrorException::class, 'thrown_at' => $context['thrown_at']], $context);
            foreach ($chainMembers as $wrapper) {
                $this->assertInstanceOf(ViewException::class, $wrapper, 'Only the view engine wraps the sanitized failure.');
            }
            $this->assertSame($entry === 'replacement', $chainMembers === [], 'Views wrap the failure; the replacement reports it directly.');
            if ($entry === 'replacement') {
                foreach ($context as $key => $value) {
                    $this->assertSame($value, $record->context[$key], "The report carries the safe context ($key).");
                }
                $this->assertSame(['operation', 'booking_id', 'link_id', 'cause', 'thrown_at', 'userId', 'exception'], array_keys($record->context), 'The report carries nothing else.');
            } else {
                // The framework reports the ViewException, which has no context(): the sanitized
                // failure is reported as its previous exception, with its class and message.
                $this->assertSame(['userId', 'exception'], array_keys($record->context), 'The report carries nothing else.');
                $this->assertMatchesRegularExpression('~\[previous exception\] \[object\] \(App\W+Services\W+Booking\W+MeetingLinkFailure\(code: 0\): Meeting link: the stored link could not be read\.~', $record->formatted);
            }

            $logged = $this->requestPart($record->formatted);
            $this->assertFu01Absent($logged, $this->fu01Secrets(), 'The log record (link or key)');
            $chain = implode("\n", $this->chainStrings($record->context['exception']));
            $this->assertFu01Absent($chain, $this->fu01Secrets(), 'The exception chain (link or key)');
            $this->assertFu01Absent($logged, $ciphertext, 'The log record (ciphertext)');
            $this->assertFu01Absent($chain, $ciphertext, 'The exception chain (ciphertext)');
        }

        // Nothing changed, and the link reads again once the failure is gone.
        $this->assertSame($rows, DB::table('booking_meeting_links')->orderBy('id')->get()->map(fn (object $row): array => (array) $row)->all());
        $this->assertSame($audit, DB::table('audit_logs')->count());
        $this->assertSame($events, DB::table('booking_events')->count());
        $decrypter->failAt = null;
        $this->assertSame($this->fu01['url'], $booking->fresh()->meetingLink->readableUrl());
    }
}
