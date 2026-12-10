<?php

namespace Tests\Feature\Booking;

use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\BookingMeetingLink;
use App\Models\Service;
use App\Models\ServiceProvider;
use App\Models\User;
use App\Services\Availability\AvailabilityService;
use App\Services\Booking\BookingAdmin;
use App\Services\Booking\BookingRefused;
use App\Services\Booking\MeetingLinkFailure;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Encryption\Encrypter;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Support\RemovesRowsBlockingRollback;
use Tests\TestCase;

/**
 * LNK-1 to LNK-8: the current meeting link of a remote booking. Sunday 2026-12-06 is a
 * working day, 09:00-16:00 Riyadh (06:00-13:00 UTC).
 */
class MeetingLinkTest extends TestCase
{
    use DatabaseMigrations;
    use RemovesRowsBlockingRollback;

    private const URL = 'https://meet.example.test/room-41?pwd=SECRETTOKEN';

    private const OTHER_URL = 'https://meet.example.test/room-77';

    private User $admin;

    private Service $service;

    private ServiceProvider $first;

    private ServiceProvider $second;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-12-01 06:00:00', 'UTC'));
        Http::preventStrayRequests();
        Notification::fake();
        $this->admin = User::factory()->admin()->create();
        $this->service = Service::factory()->active()->create(['duration_minutes' => 60]);
        $this->first = $this->provider();
        $this->second = $this->provider();
    }

    private function provider(): ServiceProvider
    {
        $provider = ServiceProvider::factory()->create();
        $this->service->providers()->attach($provider);
        app(AvailabilityService::class)->createRule($this->admin, $provider, [
            'weekday' => 0, 'start_time' => '09:00', 'end_time' => '16:00', 'delivery_method' => 'remote', 'effective_from' => '2026-12-01',
        ]);

        return $provider;
    }

    private function booking(array $extra = []): Booking
    {
        $start = CarbonImmutable::parse('2026-12-06 07:00', 'UTC');

        return Booking::factory()->create($extra + [
            'service_id' => $this->service->id, 'reserved_provider_id' => $this->first->id, 'status' => 'confirmed',
            'starts_at' => $start, 'ends_at' => $start->addHour(), 'duration_minutes' => 60, 'assigned_at' => now()->subHour(),
            'reference' => 'ANS-'.strtoupper(fake()->unique()->lexify('????????')), 'confirmed_at' => now()->subDay(),
        ]);
    }

    private function admin(): BookingAdmin
    {
        return app(BookingAdmin::class);
    }

    private function link(Booking $booking, string $url = self::URL): Booking
    {
        return $this->admin()->setMeetingLink($this->admin, $booking->id, $url);
    }

    private function actions(Booking $booking): array
    {
        return AuditLog::query()->where('subject_type', 'booking')->where('subject_id', $booking->id)->orderBy('id')->get()->map(fn ($log) => $log->action->value)->all();
    }

    private function refuses(string $reason, Closure $action): void
    {
        $links = DB::table('booking_meeting_links')->get()->all();
        $audit = AuditLog::query()->count();
        $events = DB::table('booking_events')->count();
        try {
            $action();
        } catch (BookingRefused $refused) {
            $this->assertSame($reason, $refused->reason);
            $this->assertStringNotContainsString('SECRETTOKEN', $refused->getMessage());
            $this->assertEquals($links, DB::table('booking_meeting_links')->get()->all());
            $this->assertSame($audit, AuditLog::query()->count());
            $this->assertSame($events, DB::table('booking_events')->count());

            return;
        }
        $this->fail("Expected the refusal \"{$reason}\".");
    }

    /** Nothing that leaves the link table may carry the link. */
    private function assertLinkNowhereElse(): void
    {
        foreach (['audit_logs', 'booking_events', 'bookings'] as $table) {
            $this->assertStringNotContainsString('SECRETTOKEN', json_encode(DB::table($table)->get()), $table);
        }
    }

    // --- Setting, replacing and removing ------------------------------------------------------

    public function test_setting_a_link_stores_it_encrypted_and_records_presence_only(): void
    {
        $booking = $this->booking(['assigned_at' => null]);

        $this->link($booking);

        $row = DB::table('booking_meeting_links')->sole();
        $this->assertStringNotContainsString('SECRETTOKEN', $row->url);
        $this->assertSame(self::URL, $booking->fresh()->meetingLink->url);
        $this->assertSame($this->admin->id, $row->set_by);
        $this->assertSame(['booking.meeting_link_set'], $this->actions($booking));
        $this->assertSame(['old' => false, 'new' => true], AuditLog::query()->where('subject_type', 'booking')->sole()->changes['meeting_link']);
        $this->assertSame(['meeting_link_set'], DB::table('booking_events')->pluck('event')->all());
        $this->assertLinkNowhereElse();
    }

    public function test_replacing_keeps_one_current_link_and_drops_the_previous_one(): void
    {
        $booking = $this->booking();
        $this->link($booking);
        $this->link($booking, self::OTHER_URL);
        $this->link($booking, self::OTHER_URL);

        $this->assertSame(1, DB::table('booking_meeting_links')->count());
        $this->assertSame(self::OTHER_URL, $booking->fresh()->meetingLink->url);
        $this->assertSame(['booking.meeting_link_set', 'booking.meeting_link_replaced'], $this->actions($booking), 'The same link again changes nothing.');
        $this->assertSame(['old' => true, 'new' => true], AuditLog::query()->orderByDesc('id')->first()->changes['meeting_link']);
    }

    public function test_removing_the_link_is_recorded_and_a_missing_link_changes_nothing(): void
    {
        $booking = $this->booking();
        $this->link($booking);

        $this->admin()->removeMeetingLink($this->admin, $booking->id);
        $this->admin()->removeMeetingLink($this->admin, $booking->id);

        $this->assertSame(0, DB::table('booking_meeting_links')->count());
        $this->assertSame(['booking.meeting_link_set', 'booking.meeting_link_removed'], $this->actions($booking));
        $this->assertSame(DB::table('audit_logs')->where('subject_type', 'booking')->count(), DB::table('booking_events')->count());
    }

    // --- Validation (LNK-3, owner control 4) --------------------------------------------------

    public static function unsafeLinks(): array
    {
        return [
            'http' => ['http://meet.example.test/room'],
            'javascript' => ['javascript:alert(1)'],
            'data' => ['data:text/html,<b>x</b>'],
            'no scheme' => ['meet.example.test/room'],
            'protocol relative' => ['//meet.example.test/room'],
            'credentials' => ['https://user:pass@meet.example.test/room'],
            'user only' => ['https://user@meet.example.test/room'],
            'backslash authority' => ['https://meet.example.test\\@evil.test/room'],
            'space' => ['https://meet.example.test/room 1'],
            'tab' => ["https://meet.example.test/\troom"],
            'newline' => ["https://meet.example.test/room\nX-Injected: 1"],
            'quote' => ['https://meet.example.test/"onmouseover="x'],
            'angle brackets' => ['https://meet.example.test/<script>'],
            'non ascii' => ['https://meet.example.test/غرفة'],
            'ipv4' => ['https://127.0.0.1/room'],
            'ipv6' => ['https://[::1]/room'],
            'single label host' => ['https://localhost/room'],
            'empty host' => ['https:///room'],
            'bad port' => ['https://meet.example.test:99999/room'],
            'too long' => ['https://meet.example.test/'.str_repeat('a', BookingMeetingLink::MAX_LENGTH)],
            'empty' => [''],
            'not a string' => [['https://meet.example.test/room']],
        ];
    }

    #[DataProvider('unsafeLinks')]
    public function test_unsafe_or_malformed_links_are_refused_without_any_change(mixed $url): void
    {
        $booking = $this->booking();

        $this->refuses('link', fn () => $this->admin()->setMeetingLink($this->admin, $booking->id, $url));
    }

    public function test_a_valid_link_is_trimmed_and_its_scheme_written_in_lower_case(): void
    {
        $this->assertSame('https://Meet.Example.test:8443/r/1?a=b#c', BookingMeetingLink::normalize('  HTTPS://Meet.Example.test:8443/r/1?a=b#c '));
        $this->assertSame('https://meet.example.test', BookingMeetingLink::normalize('https://meet.example.test'));
    }

    // --- Who and when (LNK-2) -----------------------------------------------------------------

    public function test_only_an_active_administrator_may_set_or_remove_a_link(): void
    {
        $booking = $this->booking();
        $provider = $this->first->user;
        $suspended = User::factory()->admin()->create(['status' => 'suspended']);

        $this->refuses('forbidden', fn () => $this->admin()->setMeetingLink($provider, $booking->id, self::URL));
        $this->refuses('forbidden', fn () => $this->admin()->setMeetingLink($suspended, $booking->id, self::URL));
        $this->link($booking);
        $this->refuses('forbidden', fn () => $this->admin()->removeMeetingLink($provider, $booking->id));
    }

    public function test_a_link_needs_a_confirmed_remote_booking_that_has_not_ended(): void
    {
        foreach (['cancelled', 'completed', 'no_show', 'expired'] as $status) {
            $booking = $this->booking(['status' => $status]);
            $this->refuses('status', fn () => $this->link($booking));
        }
        $inPerson = $this->booking(['delivery_method' => 'in_person']);
        $this->refuses('link_closed', fn () => $this->link($inPerson));

        $started = $this->booking();
        $this->travelTo(CarbonImmutable::parse('2026-12-06 07:30', 'UTC'));
        $this->link($started);
        $this->assertSame(self::URL, $started->fresh()->joinUrl(), 'A session in progress may still get its link.');
        $this->travelTo(CarbonImmutable::parse('2026-12-06 08:00', 'UTC'));
        $this->refuses('link_closed', fn () => $this->link($started, self::OTHER_URL));
        $this->refuses('link_closed', fn () => $this->admin()->removeMeetingLink($this->admin, $started->id));
    }

    public function test_demo_and_real_bookings_are_only_handled_from_their_own_mode(): void
    {
        $demo = $this->booking(['is_demo' => true]);
        $this->refuses('kind', fn () => $this->link($demo));

        config(['anis_booking.mode' => 'demo']);
        $real = $this->booking();
        $this->refuses('kind', fn () => $this->link($real));
        $this->link($demo);
        $this->assertSame(1, DB::table('booking_meeting_links')->count());
    }

    public function test_the_link_is_independent_of_assignment_and_survives_the_first_assignment(): void
    {
        $booking = $this->booking(['assigned_at' => null]);
        $this->link($booking);

        $this->admin()->assign($this->admin, $booking->id, $this->first->id);
        $this->admin()->assign($this->admin, $booking->id, $this->first->id);

        $this->assertSame(self::URL, $booking->fresh()->meetingLink->url);
    }

    // --- Removal with the operation that makes it stale (LNK-5, owner control 6) --------------

    public function test_cancelling_removes_the_link_in_the_same_operation(): void
    {
        $booking = $this->booking();
        $this->link($booking);

        $this->admin()->cancel($this->admin, $booking->id, 'طلب المستفيد عبر واتساب');

        $this->assertSame(0, DB::table('booking_meeting_links')->count());
        $this->assertSame(['booking.meeting_link_set', 'booking.cancelled', 'booking.meeting_link_removed'], $this->actions($booking));
        $this->assertSame(DB::table('audit_logs')->where('subject_type', 'booking')->count(), DB::table('booking_events')->count());
    }

    public function test_rescheduling_removes_the_link_even_with_the_same_provider(): void
    {
        $booking = $this->booking();
        $this->link($booking);

        $this->admin()->reschedule($this->admin, $booking->id, CarbonImmutable::parse('2026-12-06 10:00', 'UTC'), keepProvider: true);

        $this->assertSame(0, DB::table('booking_meeting_links')->count());
        $this->assertSame($this->first->id, $booking->fresh()->reserved_provider_id);
        $this->assertSame('booking.meeting_link_removed', last($this->actions($booking)));
    }

    public function test_reassigning_to_another_provider_removes_the_link(): void
    {
        $booking = $this->booking();
        $this->link($booking);

        $this->admin()->assign($this->admin, $booking->id, $this->second->id);

        $this->assertSame(0, DB::table('booking_meeting_links')->count());
        $this->assertSame(['booking.meeting_link_set', 'booking.reassigned', 'booking.meeting_link_removed'], $this->actions($booking));
    }

    public function test_a_failed_removal_rolls_back_the_cancellation(): void
    {
        $booking = $this->booking();
        $this->link($booking);
        DB::unprepared(DB::connection()->getDriverName() === 'sqlite'
            ? "CREATE TRIGGER fail_link_delete BEFORE DELETE ON booking_meeting_links BEGIN SELECT RAISE(ABORT, 'blocked'); END"
            : "CREATE TRIGGER fail_link_delete BEFORE DELETE ON booking_meeting_links FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'blocked'");

        try {
            $this->admin()->cancel($this->admin, $booking->id, 'طلب المستفيد عبر واتساب');
            $this->fail('The cancellation must fail with the removal.');
        } catch (RuntimeException) {
        } finally {
            DB::statement('DROP TRIGGER fail_link_delete');
        }

        $this->assertSame('confirmed', $booking->fresh()->status);
        $this->assertSame(1, DB::table('booking_meeting_links')->count());
        $this->assertSame(['booking.meeting_link_set'], $this->actions($booking));
    }

    public function test_an_administrative_closure_hides_the_link_without_deleting_it(): void
    {
        $booking = $this->booking();
        $this->link($booking);
        $this->travelTo(CarbonImmutable::parse('2026-12-06 07:10', 'UTC'));
        $this->assertSame(self::URL, $booking->fresh()->load('meetingLink')->joinUrl());

        $this->admin()->close($this->admin, $booking->id, true);

        $this->assertNull($booking->fresh()->load('meetingLink')->joinUrl());
        $this->assertSame(1, DB::table('booking_meeting_links')->count(), 'Retention stays open (SCOPE-PND-18).');
    }

    // --- Privacy (LNK-6, owner control 5) -----------------------------------------------------

    public function test_the_link_never_leaves_through_serialization(): void
    {
        $booking = $this->booking();
        $this->link($booking);

        $loaded = $booking->fresh()->load('meetingLink');
        $this->assertStringNotContainsString('SECRETTOKEN', $loaded->toJson());
        $this->assertStringNotContainsString('SECRETTOKEN', $loaded->meetingLink->toJson());
        $this->assertLinkNowhereElse();
    }

    public function test_rollback_is_refused_while_a_link_exists(): void
    {
        $this->link($this->booking());

        try {
            Artisan::call('migrate:rollback', ['--path' => ['database/migrations/2026_12_03_214840_create_booking_meeting_links_table.php'], '--force' => true]);
            $this->fail('The rollback must be refused.');
        } catch (RuntimeException $refused) {
            $this->assertStringContainsString('Rollback refused', $refused->getMessage());
        }
        $this->assertSame(1, DB::table('booking_meeting_links')->count());
    }

    // --- A link that can no longer be decrypted (review finding L-1) ---------------------------

    private function makeUnreadable(): void
    {
        $cipher = config('app.cipher');
        DB::table('booking_meeting_links')->update(['url' => (new Encrypter(Encrypter::generateKey($cipher), $cipher))->encryptString(self::URL)]);
    }

    public function test_an_unreadable_link_is_kept_until_the_administrator_replaces_or_removes_it(): void
    {
        $booking = $this->booking();
        $this->link($booking);
        $this->makeUnreadable();

        $this->assertNull($booking->fresh()->joinUrl());
        $this->assertSame(1, DB::table('booking_meeting_links')->count());

        $this->link($booking, self::OTHER_URL);
        $this->assertSame(1, DB::table('booking_meeting_links')->count());
        $this->assertSame(self::OTHER_URL, $booking->fresh()->joinUrl());

        $this->makeUnreadable();
        $this->admin()->removeMeetingLink($this->admin, $booking->id);
        $this->assertSame(0, DB::table('booking_meeting_links')->count());
        $this->assertSame(['booking.meeting_link_set', 'booking.meeting_link_replaced', 'booking.meeting_link_removed'], $this->actions($booking));
        $this->assertLinkNowhereElse();
    }

    public function test_an_unreadable_link_never_leaves_through_serialization(): void
    {
        $booking = $this->booking();
        $this->link($booking);
        $this->makeUnreadable();
        $stored = DB::table('booking_meeting_links')->value('url');

        $loaded = Booking::query()->with('meetingLink')->findOrFail($booking->id);
        $json = $loaded->toJson().json_encode($loaded->meetingLink).serialize($loaded->meetingLink->toArray());

        $this->assertStringNotContainsString($stored, $json);
        $this->assertStringNotContainsString('SECRETTOKEN', $json);
        $this->assertNull($loaded->joinUrl());
    }

    public function test_only_a_decryption_failure_is_handled(): void
    {
        $booking = $this->booking();
        $this->link($booking);
        $link = $booking->fresh()->meetingLink;
        Log::spy();
        $unrelated = null;
        $failing = Mockery::mock(Encrypter::class);
        $failing->shouldReceive('decrypt')->once()->andReturnUsing(function () use (&$unrelated): never {
            throw $unrelated = new RuntimeException('An unrelated failure.');
        });
        Model::encryptUsing($failing);

        $thrown = null;
        try {
            $link->readableUrl();
        } catch (\Throwable $failure) {
            $thrown = $failure;
        } finally {
            Model::encryptUsing(null);
        }

        // Not silenced, but replaced (L3-FU-01): the caller gets a sanitized failure that keeps
        // only the operation, the identifiers, and the original class and location.
        $this->assertInstanceOf(MeetingLinkFailure::class, $thrown, 'An unrelated failure must reach the caller, sanitized.');
        $this->assertNotSame($unrelated, $thrown);
        $this->assertNull($thrown->getPrevious(), 'The original failure is not chained.');
        $this->assertSame('Meeting link: the stored link could not be read.', $thrown->getMessage());
        $context = $thrown->context();
        $this->assertStringStartsWith('app/Models/BookingMeetingLink.php:', (string) $context['thrown_at']);
        $this->assertSame(['operation' => 'meeting_link.read', 'booking_id' => $booking->id, 'link_id' => $link->id, 'cause' => RuntimeException::class, 'thrown_at' => $context['thrown_at']], $context);
        Log::shouldNotHaveReceived('warning');
        $this->assertSame(self::URL, $booking->fresh()->meetingLink->readableUrl(), 'The default encrypter is back.');
    }
}
