<?php

namespace Tests\Feature\Rtc;

use App\Models\Booking;
use App\Models\BookingRtcSession;
use App\Models\RtcJoinGrant;
use App\Services\Booking\BookingAdmin;
use App\Services\Rtc\DeadlineRecord;
use App\Services\Rtc\RtcActivation;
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

    /** RTC07-DEF-01 (ANIS-RTC-005 8.3 item 4): removed 5 s after joining, inside the connect window. */
    public function test_an_unactivated_connection_is_removed_when_its_activation_grace_ends(): void
    {
        $meeting = $this->meeting();
        $this->at('06:00:05');
        $joined = app(RtcJoin::class)->join($meeting->id, $this->patient, 'b', null, hash('sha256', 'nonce'));
        $generation = $this->generationOf($meeting);
        $this->media->connect($generation->mediaRoom(), $generation->beneficiary_identity, 'PA_one', $joined['join_id'], now()->getTimestampMs());

        $this->assertSame(0, $this->enforce()['removed']);
        $this->at('06:00:09');
        $this->assertSame(0, $this->enforce()['removed']);
        $this->at('06:00:10');
        $this->assertSame(1, $this->enforce()['removed']);
        $this->assertSame(['not_activated'], $this->removals());
    }

    /** RTC07-DEF-01: a full reconnection (new participant id) is kept through its new R4, not taken for a replay. */
    public function test_a_full_reconnection_of_an_activated_grant_is_kept_through_its_new_activation(): void
    {
        $meeting = $this->meeting();
        $this->at('06:00:05');
        $joined = app(RtcJoin::class)->join($meeting->id, $this->patient, 'b', null, hash('sha256', 'nonce'));
        $generation = $this->generationOf($meeting);
        $room = $generation->mediaRoom();
        $this->media->connect($room, $generation->beneficiary_identity, 'PA_one', $joined['join_id'], now()->getTimestampMs());
        app(RtcActivation::class)->activate($joined['join_id'], $this->patient, 'b', 'PA_one');

        $this->at('06:00:40');
        $this->media->connect($room, $generation->beneficiary_identity, 'PA_two', $joined['join_id'], now()->getTimestampMs());
        $this->assertSame(0, $this->enforce()['removed']);
        $this->assertNull($this->media->rooms[$room]['participants'][$generation->beneficiary_identity]['permission'], 'The grace granted media.');

        $this->at('06:00:42');
        app(RtcActivation::class)->activate($joined['join_id'], $this->patient, 'b', 'PA_two');
        $this->at('06:01:30');
        $this->assertSame(0, $this->enforce()['removed']);
        $this->assertSame('PA_two', $this->media->rooms[$room]['participants'][$generation->beneficiary_identity]['sid']);
        $this->assertSame('PA_two', RtcJoinGrant::query()->whereNotNull('activated_at')->sole()->participant_sid);
    }

    /** RTC07-DEF-01: replay protection stays: a reconnection not activated within the grace is removed. */
    public function test_a_reconnection_that_does_not_activate_within_the_grace_is_removed_as_a_replay(): void
    {
        $meeting = $this->meeting();
        $this->at('06:00:05');
        $joined = app(RtcJoin::class)->join($meeting->id, $this->patient, 'b', null, hash('sha256', 'nonce'));
        $generation = $this->generationOf($meeting);
        $room = $generation->mediaRoom();
        $this->media->connect($room, $generation->beneficiary_identity, 'PA_one', $joined['join_id'], now()->getTimestampMs());
        app(RtcActivation::class)->activate($joined['join_id'], $this->patient, 'b', 'PA_one');

        $this->at('06:00:40');
        $this->media->connect($room, $generation->beneficiary_identity, 'PA_copy', $joined['join_id'], now()->getTimestampMs());
        $this->at('06:00:44');
        $this->assertSame(0, $this->enforce()['removed']);
        $this->at('06:00:45');
        $this->assertSame(1, $this->enforce()['removed']);
        $this->assertSame(['replayed_join'], $this->removals());
    }

    /** RTC07-DEF-01: the grace never outlasts a revocation or the grant's connect window. */
    public function test_the_grace_never_outlasts_a_revocation_or_the_connect_window(): void
    {
        $meeting = $this->meeting();
        $this->at('06:00:05');
        $first = app(RtcJoin::class)->join($meeting->id, $this->patient, 'b', null, hash('sha256', 'nonce'));
        $generation = $this->generationOf($meeting);
        $room = $generation->mediaRoom();
        $this->media->connect($room, $generation->beneficiary_identity, 'PA_one', $first['join_id'], now()->getTimestampMs());
        // A new join supersedes the unactivated grant: its connection goes at once, within its grace.
        $second = app(RtcJoin::class)->join($meeting->id, $this->patient, 'b', null, hash('sha256', 'nonce'));
        $this->assertSame(1, $this->enforce()['removed']);

        // A connection made just before the connect window closes is not kept past it.
        $this->at('06:01:04');
        $this->media->connect($room, $generation->beneficiary_identity, 'PA_late', $second['join_id'], now()->getTimestampMs());
        $this->assertSame(0, $this->enforce()['removed']);
        $this->at('06:01:06');
        $this->assertSame(1, $this->enforce()['removed']);
        $this->assertSame(['revoked', 'not_activated'], $this->removals());
    }

    /** RTC07-DEF-01: a join time far ahead of ANIS's clock gives no grace (fail closed). */
    public function test_a_join_time_ahead_of_the_clock_gives_no_grace(): void
    {
        $meeting = $this->meeting();
        $this->at('06:00:05');
        $joined = app(RtcJoin::class)->join($meeting->id, $this->patient, 'b', null, hash('sha256', 'nonce'));
        $generation = $this->generationOf($meeting);
        $room = $generation->mediaRoom();
        $this->media->connect($room, $generation->beneficiary_identity, 'PA_one', $joined['join_id'], now()->getTimestampMs());
        app(RtcActivation::class)->activate($joined['join_id'], $this->patient, 'b', 'PA_one');

        $this->media->connect($room, $generation->beneficiary_identity, 'PA_two', $joined['join_id'], now()->addSeconds(10)->getTimestampMs());
        $this->assertSame(1, $this->enforce()['removed']);
        $this->assertSame(['replayed_join'], $this->removals());
    }

    /** @return list<string> */
    private function revocations(): array
    {
        return DB::table('rtc_session_events')->where('event', 'grant_revoked')->orderBy('id')->pluck('detail')->map(fn ($detail) => json_decode($detail, true)['reason'])->all();
    }

    /** CT-01-C04-A1 (b): the grant of a connection removed as not activated is revoked, once, before the removal. */
    public function test_a_connection_removed_as_not_activated_has_its_grant_revoked_once(): void
    {
        $meeting = $this->meeting();
        $this->at('06:00:05');
        $joined = app(RtcJoin::class)->join($meeting->id, $this->patient, 'b', null, hash('sha256', 'nonce'));
        $generation = $this->generationOf($meeting);
        $this->media->connect($generation->mediaRoom(), $generation->beneficiary_identity, 'PA_one', $joined['join_id'], now()->getTimestampMs());

        // Within the grace: neither removed nor revoked.
        $this->assertSame(0, $this->enforce()['removed']);
        $this->assertNull(RtcJoinGrant::query()->sole()->revoked_at);

        $this->at('06:00:10');
        $this->assertSame(1, $this->enforce()['removed']);
        $this->assertSame('not_activated', RtcJoinGrant::query()->sole()->revoke_reason);
        // The same connection back again (its grant now revoked): removed as revoked, no second revocation.
        $this->media->connect($generation->mediaRoom(), $generation->beneficiary_identity, 'PA_again', $joined['join_id'], now()->getTimestampMs());
        $this->assertSame(1, $this->enforce()['removed']);
        $this->assertSame(['not_activated', 'revoked'], $this->removals());
        $this->assertSame(['not_activated'], $this->revocations());
    }

    /** CT-01-C04-A1 (b): an activated grant is never revoked by the sweep, a replay included. */
    public function test_the_sweep_never_revokes_an_activated_grant(): void
    {
        $meeting = $this->meeting();
        $this->at('06:00:05');
        $joined = app(RtcJoin::class)->join($meeting->id, $this->patient, 'b', null, hash('sha256', 'nonce'));
        $generation = $this->generationOf($meeting);
        $room = $generation->mediaRoom();
        $this->media->connect($room, $generation->beneficiary_identity, 'PA_one', $joined['join_id'], now()->getTimestampMs());
        app(RtcActivation::class)->activate($joined['join_id'], $this->patient, 'b', 'PA_one');

        $this->at('06:00:40');
        $this->media->connect($room, $generation->beneficiary_identity, 'PA_copy', $joined['join_id'], now()->getTimestampMs());
        $this->at('06:00:46');
        $this->assertSame(1, $this->enforce()['removed']);
        $this->assertSame(['replayed_join'], $this->removals());
        $grant = RtcJoinGrant::query()->sole();
        $this->assertNull($grant->revoked_at);
        $this->assertSame($generation->id.':beneficiary', $grant->live_key);
        $this->assertSame([], $this->revocations());
    }

    /** CT-01-C04-A1 (b): R4 committing during the sweep wins; the grant is not revoked and its connection is kept. */
    public function test_a_grant_activated_during_the_sweep_is_neither_revoked_nor_removed(): void
    {
        $meeting = $this->meeting();
        $this->at('06:00:05');
        $joined = app(RtcJoin::class)->join($meeting->id, $this->patient, 'b', null, hash('sha256', 'nonce'));
        $generation = $this->generationOf($meeting);
        $room = $generation->mediaRoom();
        $this->media->connect($room, $generation->beneficiary_identity, 'PA_one', $joined['join_id'], now()->getTimestampMs());
        $this->at('06:00:10');
        // Between the sweep's verdict and its revocation, R4 activates the grant for this connection.
        $this->media->onList = function (int $call): void {
            if ($call === 2) {
                RtcJoinGrant::query()->update(['activated_at' => now(), 'participant_sid' => 'PA_one']);
            }
        };

        $this->assertSame(0, $this->app->make(RtcEnforcer::class)->sweep($generation));
        $this->assertNull(RtcJoinGrant::query()->sole()->revoked_at);
        $this->assertSame('PA_one', $this->media->rooms[$room]['participants'][$generation->beneficiary_identity]['sid']);
        $this->assertSame([], $this->revocations());
    }

    /** CT-01-C04-A1 (b): an identity taken by a newer connection is left to that connection's own grant. */
    public function test_a_newer_connection_of_the_same_identity_and_its_grant_are_untouched(): void
    {
        $meeting = $this->meeting();
        $this->at('06:00:05');
        $old = app(RtcJoin::class)->join($meeting->id, $this->patient, 'b', null, hash('sha256', 'nonce'));
        $generation = $this->generationOf($meeting);
        $room = $generation->mediaRoom();
        $this->media->connect($room, $generation->beneficiary_identity, 'PA_old', $old['join_id'], now()->getTimestampMs());
        $this->at('06:00:10');
        $new = null;
        // While the sweep judges the old connection, the user joins again and the new connection takes the identity.
        $this->media->onList = function (int $call) use (&$new, $meeting, $room, $generation): void {
            if ($call === 2) {
                $new = app(RtcJoin::class)->join($meeting->id, $this->patient, 'b', null, hash('sha256', 'nonce'));
                $this->media->connect($room, $generation->beneficiary_identity, 'PA_new', $new['join_id'], now()->getTimestampMs());
            }
        };

        $this->assertSame(0, $this->app->make(RtcEnforcer::class)->sweep($generation));
        $this->media->onList = null;
        $this->assertSame('PA_new', $this->media->rooms[$room]['participants'][$generation->beneficiary_identity]['sid']);
        $this->assertNull(RtcJoinGrant::query()->where('join_id_hash', RtcGrantSecrets::hash($new['join_id']))->sole()->revoked_at);
        $this->assertSame('superseded', RtcJoinGrant::query()->where('join_id_hash', RtcGrantSecrets::hash($old['join_id']))->sole()->revoke_reason);
        $this->assertSame([], $this->revocations());
        // The new connection activates normally.
        app(RtcActivation::class)->activate($new['join_id'], $this->patient, 'b', 'PA_new');
        $this->assertSame(0, $this->enforce()['removed']);
    }

    /** @return list<string> */
    private function removals(): array
    {
        return DB::table('rtc_session_events')->where('event', 'participant_removed')->orderBy('id')->pluck('detail')->map(fn ($detail) => json_decode($detail, true)['refusal'])->all();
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
