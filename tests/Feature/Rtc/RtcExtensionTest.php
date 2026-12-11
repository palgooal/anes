<?php

namespace Tests\Feature\Rtc;

use App\Models\Booking;
use App\Models\BookingRtcSession;
use App\Models\ServiceProvider;
use App\Services\Availability\AvailabilityService;
use App\Services\Booking\BookingAdmin;
use App\Services\Booking\BookingRefused;
use App\Services\Booking\BookingService;
use App\Services\Rtc\DeadlineRecord;
use App\Services\Rtc\RtcExtension;
use App\Services\Rtc\RtcJoin;
use App\Services\Rtc\RtcRefused;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Tests\Support\RemovesRowsBlockingRollback;
use Tests\Support\RtcMeetingFixture;
use Tests\TestCase;

/**
 * The extension service, T1 and T2 (B7): VER-BE-10, the R5 errors, F-01 with the real service,
 * RTC-G2-OBS-01 and OBS-02. Real row locks are proven on MariaDB in RtcConcurrencyTest; the media
 * server is the in-memory fake, so the media path itself stays unverified here.
 */
class RtcExtensionTest extends TestCase
{
    use DatabaseMigrations;
    use RemovesRowsBlockingRollback;
    use RtcMeetingFixture;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpMeeting();
    }

    protected function tearDown(): void
    {
        $this->removeRowsBlockingRollback();
        parent::tearDown();
    }

    /** The meeting joined by both sides, so its room exists and the generation is live. */
    private function liveMeeting(string $start = '06:00'): Booking
    {
        $meeting = $this->meeting($start);
        $this->at($start.':05');
        app(RtcJoin::class)->join($meeting->id, $this->guide, 'p', null, hash('sha256', 'nonce'));

        return $meeting;
    }

    /** @return array<string, mixed> */
    private function extend(Booking $booking, int $minutes = 10, ?string $requestId = null, $user = null): array
    {
        return app(RtcExtension::class)->extend($booking->id, $user ?? $this->guide, $minutes, $requestId ?? (string) Str::uuid());
    }

    private function refusal(Closure $operation): string
    {
        try {
            $operation();
        } catch (RtcRefused $refused) {
            return $refused->reason;
        }
        $this->fail('Expected a refusal.');
    }

    private function freeAt(string $time): bool
    {
        $slots = app(BookingService::class)->availableSlots($this->service->id, '2026-12-06', '2026-12-06');

        return in_array(CarbonImmutable::parse('2026-12-06 '.$time, 'UTC')->toIso8601String(), array_column($slots, 'starts_at'), true);
    }

    public function test_a_confirmed_extension_moves_only_the_meetings_end_and_writes_a_signed_deadline(): void
    {
        $meeting = $this->liveMeeting();
        $this->at('06:56:00');
        $requestId = (string) Str::uuid();

        $result = $this->extend($meeting, 10, $requestId);

        $this->assertSame(['2026-12-06T07:10:00Z', 600, 'confirmed'], [$result['effective_ends_at'], $result['extended_seconds'], $result['state']]);
        $generation = $this->generationOf($meeting);
        $this->assertSame([2, $this->guide->id], [$generation->deadline_seq, $generation->extended_by]);
        $record = app(DeadlineRecord::class)->verify($this->media->rooms[$generation->mediaRoom()]['metadata'], $generation->mediaRoom());
        $this->assertSame([CarbonImmutable::parse('2026-12-06 07:10', 'UTC')->getTimestamp(), 2], [$record['deadline'], $record['seq']]);
        // The booking's own time and buffer never change (D-06-C04).
        $this->assertSame(['2026-12-06 07:00:00', 10], [$meeting->fresh()->ends_at->toDateTimeString(), $meeting->fresh()->buffer_minutes]);

        // Idempotent: the same request id returns the first outcome and writes nothing.
        $this->assertSame($result['effective_ends_at'], $this->extend($meeting, 15, $requestId)['effective_ends_at']);
        $this->assertSame(1, DB::table('rtc_session_events')->where('event', 'extension_accepted')->count());
        // A new request is the second extension: refused.
        $this->assertSame('already_extended', $this->refusal(fn () => $this->extend($meeting, 5)));
    }

    public function test_the_extension_policy_and_its_error_codes(): void
    {
        $meeting = $this->liveMeeting();
        $this->at('06:54:59');
        $this->assertSame('window_not_open', $this->refusal(fn () => $this->extend($meeting)));
        $this->at('06:56:00');
        $this->assertSame('not_provider', $this->refusal(fn () => $this->extend($meeting, user: $this->patient)));
        $this->assertSame('not_found', $this->refusal(fn () => $this->extend($meeting, user: $this->admin)));
        $this->assertSame('invalid_minutes', $this->refusal(fn () => $this->extend($meeting, 7)));
        $this->assertSame('invalid_request', $this->refusal(fn () => app(RtcExtension::class)->extend($meeting->id, $this->guide, 5, 'not-a-uuid')));
        $this->at('06:59:58.500');
        $this->assertSame('final_seconds', $this->refusal(fn () => $this->extend($meeting)));
        $this->at('07:00:00');
        $this->assertSame('ended', $this->refusal(fn () => $this->extend($meeting)));
        // A refused request keeps its first outcome too.
        $requestId = (string) Str::uuid();
        $this->at('06:56:00');
        $this->assertSame('not_provider', $this->refusal(fn () => $this->extend($meeting, 5, $requestId, $this->patient)));
        $this->assertSame('not_provider', $this->refusal(fn () => $this->extend($meeting, 5, $requestId, $this->guide)));

        // HTTP: the contract's status codes.
        $this->actingAs($this->guide)->postJson(route('rtc.extend', $meeting->id), ['minutes' => 20, 'request_id' => (string) Str::uuid()])
            ->assertStatus(422)->assertJson(['error' => 'invalid_minutes']);
        $this->actingAs($this->patient)->postJson(route('rtc.extend', $meeting->id), ['minutes' => 5, 'request_id' => (string) Str::uuid()])
            ->assertForbidden()->assertJson(['error' => 'not_provider']);
        $this->actingAs($this->guide)->postJson(route('rtc.extend', $meeting->id), ['minutes' => 5, 'request_id' => (string) Str::uuid()])
            ->assertOk()->assertJson(['state' => 'confirmed', 'extended_seconds' => 300]);
    }

    public function test_a_provider_busy_or_unavailable_after_the_meeting_cannot_extend(): void
    {
        $meeting = $this->liveMeeting();
        // Another booking at 07:15 with the 10-minute buffer: 10 minutes fit, 15 do not.
        $next = $this->meeting('07:15');
        BookingRtcSession::query()->where('booking_id', $next->id)->delete();
        $this->at('06:56:00');
        $this->assertSame('conflict', $this->refusal(fn () => $this->extend($meeting, 15)));
        $this->assertSame('confirmed', $this->extend($meeting, 5)['state']);

        // The provider's availability ends at 13:00 UTC; a closure counts too.
        $late = $this->liveMeeting('12:00');
        $this->at('12:56:00');
        $this->assertSame('unavailable', $this->refusal(fn () => $this->extend($late, 5)));
        $this->assertSame(0, $this->generationOf($late)->extended_seconds);
    }

    public function test_an_unconfirmed_deadline_reverts_and_keeps_the_extended_time_held_until_the_revert_is_confirmed(): void
    {
        $meeting = $this->liveMeeting();
        $this->at('06:56:00');
        $this->media->failNextMetadataWrites = 1;

        $this->assertSame('not_confirmed', $this->refusal(fn () => $this->extend($meeting, 15)));

        $generation = $this->generationOf($meeting);
        // Sequences: 1 at the join, 2 for the extension that failed, 3 for the earlier end written back.
        $this->assertSame(['reverted', '2026-12-06 07:00:00', 900, 3], [$generation->extension_state, $generation->effective_ends_at->toDateTimeString(), $generation->extended_seconds, $generation->deadline_seq]);
        // The earlier end was written back with the higher sequence and read back: capacity released.
        $record = app(DeadlineRecord::class)->verify($this->media->rooms[$generation->mediaRoom()]['metadata'], $generation->mediaRoom());
        $this->assertSame([CarbonImmutable::parse('2026-12-06 07:00', 'UTC')->getTimestamp(), 3], [$record['deadline'], $record['seq']]);
        $this->assertNotNull($generation->capacity_released_at);
        $this->assertSame('already_extended', $this->refusal(fn () => $this->extend($meeting, 5)));
    }

    public function test_when_the_revert_is_not_confirmed_either_the_extended_time_stays_held(): void
    {
        Log::spy();
        $meeting = $this->liveMeeting();
        $this->at('06:56:00');
        $this->media->failMetadata = true;

        $this->assertSame('not_confirmed', $this->refusal(fn () => $this->extend($meeting, 15)));

        $generation = $this->generationOf($meeting);
        $this->assertSame(['reverted', null], [$generation->extension_state, $generation->capacity_released_at]);
        Log::shouldHaveReceived('critical')->with('rtc_deadline_record_unconfirmed', ['booking_rtc_session_id' => $generation->id]);
        // 07:15 is blocked until 07:25 (extended end plus buffer); 07:30 is free.
        $this->assertFalse($this->freeAt('07:15'));
        $this->assertTrue($this->freeAt('07:30'));
    }

    /** F-01 with the real service: closing the booking does not give back the extended time. */
    public function test_a_booking_closed_during_an_extended_meeting_keeps_the_extended_time_held(): void
    {
        $meeting = $this->liveMeeting();
        $this->at('06:56:00');
        $this->extend($meeting, 15);
        $this->assertFalse($this->freeAt('07:15'));

        app(BookingAdmin::class)->close($this->admin, $meeting->id, true);

        $this->assertSame('completed', $meeting->fresh()->status);
        $this->assertSame('ending', $this->generationOf($meeting)->status);
        $this->assertFalse($this->freeAt('07:15'));
        $this->assertTrue($this->freeAt('07:30'));
        // The closed meeting cannot be extended again.
        $this->assertSame('ended', $this->refusal(fn () => $this->extend($meeting, 5)));
    }

    /**
     * RTC-G2-OBS-01: a booking with a meeting in progress can no longer be rescheduled, reassigned or
     * cancelled ("started", decided under the booking lock), and a room exists only after a join from
     * starts_at. So no booking change can move the meeting away from the capacity it holds.
     */
    public function test_a_meeting_in_progress_cannot_be_moved_away_from_its_capacity(): void
    {
        $second = ServiceProvider::factory()->create();
        $this->service->providers()->attach($second);
        app(AvailabilityService::class)->createRule($this->admin, $second, [
            'weekday' => 0, 'start_time' => '09:00', 'end_time' => '16:00', 'delivery_method' => 'remote', 'effective_from' => '2026-12-06',
        ]);
        $meeting = $this->meeting();
        $admin = app(BookingAdmin::class);

        // One second before the start: no room can exist, so the change ends the generation at once.
        $this->at('05:59:59');
        $this->assertSame('too_early', $this->refusal(fn () => app(RtcJoin::class)->join($meeting->id, $this->guide, 'p', null, hash('sha256', 'n'))));
        $admin->assign($this->admin, $meeting->id, $second->id);
        $ended = BookingRtcSession::query()->where('booking_id', $meeting->id)->sole();
        $this->assertSame(['ended', null, 'reassigned'], [$ended->status, $ended->room_created_at, $ended->end_reason]);

        // From the start: joined and extended, then every change that would move it is refused.
        $live = $this->liveMeeting('08:00');
        $this->at('08:56:00');
        $this->extend($live, 15);
        foreach ([
            fn () => $admin->reschedule($this->admin, $live->id, CarbonImmutable::parse('2026-12-06 11:00', 'UTC')),
            fn () => $admin->assign($this->admin, $live->id, $second->id),
            fn () => $admin->cancel($this->admin, $live->id, 'سبب الاختبار', true),
        ] as $change) {
            try {
                $change();
                $this->fail('A change of a started booking was accepted.');
            } catch (BookingRefused $refused) {
                $this->assertSame('started', $refused->reason);
            }
        }
        $this->assertSame(['08:00', $this->provider->id], [$live->fresh()->starts_at->format('H:i'), $live->fresh()->reserved_provider_id]);
        $this->assertSame(['live', 900], [$this->generationOf($live)->status, $this->generationOf($live)->extended_seconds]);
        // With the second provider out of the service, the first is the only one: still held to 09:25.
        $this->service->providers()->detach($second);
        $this->assertFalse($this->freeAt('09:15'));
        $this->assertTrue($this->freeAt('09:30'));
    }

    /**
     * RTC-G2-OBS-02: a booking that only holds capacity (F-01) is not counted by leastBusy(): the
     * count orders providers by their active bookings of the day, and freeProviders() alone decides
     * who is free. A provider is never chosen for a slot its held time covers.
     */
    public function test_held_capacity_blocks_a_provider_without_counting_as_a_booking(): void
    {
        $engine = app(BookingService::class);
        $leastBusy = Closure::bind(fn (array $free, array $busy) => $this->leastBusy($free, $busy, '2026-12-06'), $engine, BookingService::class);
        $occupancy = Closure::bind(fn (array $providers) => $this->occupancy($providers, CarbonImmutable::parse('2026-12-06 06:00', 'UTC'), CarbonImmutable::parse('2026-12-06 13:00', 'UTC'), [], false, true), $engine, BookingService::class);
        $second = ServiceProvider::factory()->create();
        $meeting = $this->liveMeeting();
        $this->at('06:56:00');
        $this->extend($meeting, 15);
        app(BookingAdmin::class)->close($this->admin, $meeting->id, true);
        $this->meeting('10:00', ['reserved_provider_id' => $second->id]);

        $busy = $occupancy([$this->provider->id, $second->id]);

        $this->assertSame('2026-12-06 07:15:00', collect($busy)->firstWhere('id', $meeting->id)->busyUntil()->toDateTimeString());
        // The held booking does not count: the first provider has no active booking that day.
        $this->assertSame($this->provider->id, $leastBusy([$this->provider->id, $second->id], $busy));
    }
}
