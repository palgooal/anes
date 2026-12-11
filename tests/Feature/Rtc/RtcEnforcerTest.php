<?php

namespace Tests\Feature\Rtc;

use App\Models\Booking;
use App\Models\BookingRtcSession;
use App\Models\RtcJoinGrant;
use App\Services\Booking\BookingAdmin;
use App\Services\Rtc\DeadlineRecord;
use App\Services\Rtc\RtcEnforcer;
use App\Services\Rtc\RtcExtension;
use App\Services\Rtc\RtcGrantSecrets;
use App\Services\Rtc\RtcJoin;
use App\Services\Rtc\RtcRefused;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Tests\Support\RemovesRowsBlockingRollback;
use Tests\Support\RtcMeetingFixture;
use Tests\TestCase;

/**
 * B9, the ANIS enforcer (VER-BE-12, VER-BE-14, VER-BE-16; VER-FI-03 and 05 at code level). The
 * media server is the in-memory fake: these tests prove ANIS's decisions and records, not that a
 * real room disappears (VER-INT, VER-LNX).
 */
class RtcEnforcerTest extends TestCase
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

    /** The meeting joined by the provider, so its room exists and the generation is live. */
    private function liveMeeting(string $start = '06:00'): Booking
    {
        $meeting = $this->meeting($start);
        $this->at($start.':05');
        app(RtcJoin::class)->join($meeting->id, $this->guide, 'p', null, hash('sha256', 'nonce'));

        return $meeting;
    }

    private function enforce(): array
    {
        return app(RtcEnforcer::class)->run();
    }

    /** @return list<string> */
    private function events(Booking $meeting): array
    {
        return DB::table('rtc_session_events')->where('booking_rtc_session_id', $this->generationOf($meeting)->id)->where('source', 'enforcer')->orderBy('id')->pluck('event')->all();
    }

    public function test_a_meeting_is_ended_at_its_effective_end_and_only_after_the_room_is_verified_absent(): void
    {
        $meeting = $this->liveMeeting();
        $room = $this->generationOf($meeting)->mediaRoom();

        $this->at('06:59:59');
        $this->assertSame(0, $this->enforce()['claimed']);
        $this->assertArrayHasKey($room, $this->media->rooms);

        $this->at('07:00:00');
        $this->assertSame(['claimed' => 1, 'ended' => 1], array_intersect_key($this->enforce(), ['claimed' => 0, 'ended' => 0]));

        $generation = $this->generationOf($meeting);
        $this->assertSame(['ended', 'deadline', null], [$generation->status, $generation->end_reason, $generation->active_booking_id]);
        $this->assertNotNull($generation->end_verified_at);
        $this->assertNotNull($generation->capacity_released_at);
        $this->assertArrayNotHasKey($room, $this->media->rooms);
        $this->assertSame(['session_ended'], RtcJoinGrant::query()->pluck('revoke_reason')->unique()->values()->all());
        $this->assertSame(['end_claimed', 'end_verified'], $this->events($meeting));
        $this->assertSame(['reason' => 'deadline', 'overrun_s' => 0], json_decode(DB::table('rtc_session_events')->where('event', 'end_verified')->value('detail'), true));

        // The meeting is over: a new join is refused and no next generation is created (no revival).
        $this->at('07:00:05');
        try {
            app(RtcJoin::class)->join($meeting->id, $this->patient, 'b', null, hash('sha256', 'nonce'));
            $this->fail('A join after the end was accepted.');
        } catch (RtcRefused $refused) {
            $this->assertSame('ended', $refused->reason);
        }
        $this->assertSame(1, BookingRtcSession::query()->where('booking_id', $meeting->id)->count());
    }

    public function test_an_extended_meeting_ends_at_its_extended_end(): void
    {
        $meeting = $this->liveMeeting();
        $this->at('06:56:00');
        app(RtcExtension::class)->extend($meeting->id, $this->guide, 10, (string) Str::uuid());

        $this->at('07:09:59');
        $this->assertSame(0, $this->enforce()['claimed']);
        $this->at('07:10:00');
        $this->assertSame(1, $this->enforce()['ended']);
    }

    public function test_an_unverified_end_keeps_the_meeting_ending_and_its_capacity_held_and_alerts(): void
    {
        Log::spy();
        $meeting = $this->liveMeeting();
        $this->at('06:56:00');
        app(RtcExtension::class)->extend($meeting->id, $this->guide, 15, (string) Str::uuid());
        $this->at('07:15:00');
        $this->media->down = true;

        $this->assertSame(['claimed' => 1, 'unverified' => 1], array_intersect_key($this->enforce(), ['claimed' => 0, 'unverified' => 0]));
        $generation = $this->generationOf($meeting);
        $this->assertSame(['ending', null, null], [$generation->status, $generation->end_verified_at, $generation->capacity_released_at]);
        Log::shouldHaveReceived('critical')->with('rtc_termination_unverified', ['booking_rtc_session_id' => $generation->id, 'attempt' => 1])->once();

        // Retried every pass; recorded and alerted at most every ten seconds.
        $this->at('07:15:05');
        $this->enforce();
        $this->at('07:15:11');
        $this->enforce();
        $this->assertSame([1, 2], DB::table('rtc_session_events')->where('event', 'end_unverified')->orderBy('id')->pluck('detail')->map(fn ($detail) => json_decode($detail, true)['attempt'])->all());
        $this->assertSame(11, json_decode(DB::table('rtc_session_events')->where('event', 'end_unverified')->orderByDesc('id')->value('detail'), true)['overrun_s']);

        // The media server answers again: the end is verified and the capacity released.
        $this->media->down = false;
        $this->at('07:15:20');
        $this->assertSame(1, $this->enforce()['ended']);
        $this->assertNotNull($this->generationOf($meeting)->capacity_released_at);
    }

    public function test_a_booking_change_ends_the_meeting_through_the_enforcer_and_frees_the_time_early(): void
    {
        $meeting = $this->liveMeeting();
        $this->at('06:30:00');
        app(BookingAdmin::class)->close($this->admin, $meeting->id, true);
        $this->assertSame('ending', $this->generationOf($meeting)->status);

        $this->enforce();

        $generation = $this->generationOf($meeting);
        $this->assertSame(['ended', 'closed'], [$generation->status, $generation->end_reason]);
        $this->assertSame('2026-12-06 06:30:00', $generation->capacity_released_at->toDateTimeString());
    }

    public function test_a_meeting_switched_to_the_link_needs_two_absent_reads_and_keeps_its_capacity_until_its_effective_end(): void
    {
        $meeting = $this->liveMeeting();
        $this->at('06:56:00');
        app(RtcExtension::class)->extend($meeting->id, $this->guide, 15, (string) Str::uuid());
        // The claim a switch to the external link makes (B10 owns the route; N-04-C02 is verified here).
        $this->at('06:58:00');
        BookingRtcSession::query()->whereKey($this->generationOf($meeting)->id)->update(['status' => 'ending', 'end_reason' => 'switched_to_link', 'end_claimed_at' => now()]);

        $this->assertSame(0, $this->enforce()['ended']);
        $this->at('06:58:01');
        $this->assertSame(0, $this->enforce()['ended']);
        $this->at('06:58:02');
        $this->assertSame(1, $this->enforce()['ended']);

        $generation = $this->generationOf($meeting);
        $this->assertSame(['ended', null], [$generation->status, $generation->capacity_released_at]);
        $this->at('07:14:59');
        $this->assertSame(0, $this->enforce()['released']);
        $this->at('07:15:00');
        $this->assertSame(1, $this->enforce()['released']);
    }

    public function test_the_technical_switch_off_ends_live_meetings_and_keeps_every_pin(): void
    {
        $live = $this->liveMeeting();
        $pinned = $this->meeting('09:00');
        config(['anis_rtc.enabled' => false]);
        $this->at('06:20:00');

        $this->enforce();

        $this->assertSame(['ended', 'rtc_disabled'], [$this->generationOf($live)->status, $this->generationOf($live)->end_reason]);
        $this->assertSame('provisioned', $this->generationOf($pinned)->status);
        $this->assertSame(2, BookingRtcSession::query()->count());
    }

    public function test_the_deadline_record_is_reconciled_and_a_failed_extension_is_settled(): void
    {
        // The revert record could not be written: the earlier end is reconciled, then the capacity released.
        $reverted = $this->liveMeeting();
        $this->at('06:56:00');
        $this->media->failMetadata = true;
        try {
            app(RtcExtension::class)->extend($reverted->id, $this->guide, 15, (string) Str::uuid());
        } catch (RtcRefused) {
        }
        $this->media->failMetadata = false;
        $generation = $this->generationOf($reverted);
        $this->assertSame(['reverted', null], [$generation->extension_state, $generation->capacity_released_at]);
        // The media server still holds the extended record of the failed attempt (seq 2, 07:15).
        $room = $generation->mediaRoom();
        $this->media->rooms[$room]['metadata'] = app(DeadlineRecord::class)->encode($room, 1, strtotime('2026-12-06 07:15:00 UTC'), 2, now()->getTimestamp(), 900);

        $this->assertSame(1, $this->enforce()['reconciled']);

        $generation = $this->generationOf($reverted);
        $record = app(DeadlineRecord::class)->verify($this->media->rooms[$room]['metadata'], $room);
        $this->assertSame([strtotime('2026-12-06 07:00:00 UTC'), 4, 4], [$record['deadline'], $record['seq'], $generation->deadline_seq]);
        $this->assertNotNull($generation->capacity_released_at);
        $this->assertSame(0, $this->enforce()['reconciled']);
    }

    public function test_an_extension_left_pending_by_a_crash_is_confirmed_and_one_in_flight_is_left_alone(): void
    {
        $meeting = $this->liveMeeting();
        $generation = $this->generationOf($meeting);
        // T1 committed, then the process stopped before the record was written (VER-FI-05).
        $this->at('06:56:00');
        $generation->forceFill(['effective_ends_at' => '2026-12-06 07:10:00', 'extended_seconds' => 600, 'extension_state' => 'pending',
            'extended_at' => now(), 'deadline_seq' => $generation->deadline_seq + 1])->save();

        $this->at('06:56:20');
        $this->assertSame(0, $this->enforce()['reconciled']);
        $this->assertSame('pending', $this->generationOf($meeting)->extension_state);

        $this->at('06:56:31');
        $this->assertSame(1, $this->enforce()['reconciled']);
        $generation = $this->generationOf($meeting);
        $this->assertSame(['confirmed', 3], [$generation->extension_state, $generation->deadline_seq]);
        $record = app(DeadlineRecord::class)->verify($this->media->rooms[$generation->mediaRoom()]['metadata'], $generation->mediaRoom());
        $this->assertSame([strtotime('2026-12-06 07:10:00 UTC'), 3], [$record['deadline'], $record['seq']]);
    }

    public function test_the_sweep_removes_every_connection_that_is_not_an_authorized_join(): void
    {
        $meeting = $this->meeting();
        $this->at('06:00:05');
        $provider = app(RtcJoin::class)->join($meeting->id, $this->guide, 'p', null, hash('sha256', 'nonce'));
        $beneficiary = app(RtcJoin::class)->join($meeting->id, $this->patient, 'b', null, hash('sha256', 'nonce'));
        $generation = $this->generationOf($meeting);
        $room = $generation->mediaRoom();
        $this->media->connect($room, $generation->provider_identity, 'PA_provider', $provider['join_id']);
        $this->media->connect($room, $generation->beneficiary_identity, 'PA_beneficiary', $beneficiary['join_id']);
        $this->media->connect($room, 'stranger', 'PA_stranger', $provider['join_id']);
        RtcJoinGrant::query()->where('join_id_hash', RtcGrantSecrets::hash($provider['join_id']))->update(['activated_at' => now(), 'participant_sid' => 'PA_provider', 'live_key' => $generation->id.':provider']);

        // Within the connect window: the beneficiary may still activate; the stranger is removed.
        $this->assertSame(1, $this->enforce()['removed']);
        $this->assertSame([$generation->provider_identity, $generation->beneficiary_identity], array_keys($this->media->rooms[$room]['participants']));

        // After the window, the unactivated connection goes; a second connection with the provider's copied join too.
        $this->at('06:01:10');
        $this->media->connect($room, $generation->provider_identity, 'PA_copy', $provider['join_id']);
        $this->assertSame(2, $this->enforce()['removed']);
        $this->assertSame([], array_keys($this->media->rooms[$room]['participants']));
        $this->assertEqualsCanonicalizing(['unknown_identity', 'not_activated', 'replayed_join'], DB::table('rtc_session_events')->where('event', 'participant_removed')->orderBy('id')->pluck('detail')->map(fn ($detail) => json_decode($detail, true)['refusal'])->all());
    }

    /** VER-BE-14: meeting events never change a booking or a session result. */
    public function test_ending_a_meeting_changes_no_booking_and_records_no_session_result(): void
    {
        $meeting = $this->liveMeeting();
        $before = DB::table('bookings')->where('id', $meeting->id)->first();
        $this->at('07:00:00');

        $this->artisan('rtc:enforce', ['--once' => true])->assertSuccessful();

        $this->assertSame('ended', $this->generationOf($meeting)->status);
        $this->assertEquals($before, DB::table('bookings')->where('id', $meeting->id)->first());
        $this->assertSame(0, DB::table('session_results')->count());
    }
}
