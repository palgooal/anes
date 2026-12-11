<?php

namespace Tests\Feature\Rtc;

use App\AuditAction;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\BookingRtcSession;
use App\Services\Booking\BookingAdmin;
use App\Services\Booking\BookingRefused;
use App\Services\Rtc\RtcEnforcer;
use App\Services\Rtc\RtcExtension;
use App\Services\Rtc\RtcJoin;
use App\Services\Rtc\RtcRefused;
use Closure;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Support\RemovesRowsBlockingRollback;
use Tests\Support\RtcMeetingFixture;
use Tests\TestCase;

/**
 * B10, the permanent switch to the external link (R10; ANIS-RTC-005 11; N-04; VER-BE-08, 09, 24, 25)
 * and the administrator's end and card (R9, R11). The media server is the in-memory fake: the two
 * absent reads are ANIS's decision on what that fake answers, not proof that a real room is gone.
 */
class RtcFallbackTest extends TestCase
{
    use DatabaseMigrations;
    use RemovesRowsBlockingRollback;
    use RtcMeetingFixture;

    private const URL = 'https://meet.example.test/room-77?pwd=SECRETTOKEN';

    private const REASON = 'Media path failing for this session.';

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

    private function liveMeeting(): Booking
    {
        $meeting = $this->meeting();
        $this->at('06:00:05');
        app(RtcJoin::class)->join($meeting->id, $this->guide, 'p', null, hash('sha256', 'nonce'));

        return $meeting;
    }

    private function switchToLink(Booking $meeting, array $body = ['reason' => self::REASON, 'confirm_permanent' => true]): TestResponse
    {
        return $this->actingAs($this->admin)->postJson(route('staff.bookings.rtc.switch', $meeting), $body);
    }

    private function refusal(Closure $operation): string
    {
        try {
            $operation();
        } catch (RtcRefused|BookingRefused $refused) {
            return $refused->reason;
        }
        $this->fail('The operation was not refused.');
    }

    private function setLink(Booking $meeting): void
    {
        app(BookingAdmin::class)->setMeetingLink($this->admin, $meeting->id, self::URL);
    }

    public function test_the_switch_ends_the_meeting_and_opens_the_link_only_after_two_absent_reads(): void
    {
        $meeting = $this->liveMeeting();
        $room = $this->generationOf($meeting)->mediaRoom();
        $this->at('06:20:00');

        $this->switchToLink($meeting, ['reason' => self::REASON])->assertStatus(422)->assertJson(['error' => 'confirm_permanent']);
        $this->switchToLink($meeting, ['reason' => 'short', 'confirm_permanent' => true])->assertStatus(422)->assertJson(['error' => 'reason']);
        $this->assertSame('live', $this->generationOf($meeting)->status);

        // Claimed: every grant revoked, the room deleted, one absent read so far. Neither channel is open.
        $this->switchToLink($meeting)->assertStatus(202)->assertJson(['state' => 'ending', 'verified' => false]);
        $generation = $this->generationOf($meeting);
        $this->assertSame(['ending', 'switched_to_link', $this->admin->id], [$generation->status, $generation->end_reason, $generation->ended_by]);
        $this->assertSame(0, DB::table('rtc_join_grants')->whereNull('revoked_at')->count());
        $this->assertArrayNotHasKey($room, $this->media->rooms);
        $this->assertSame('switched_to_link', $this->refusal(fn () => app(RtcJoin::class)->join($meeting->id, $this->patient, 'b', null, hash('sha256', 'n'))));
        $this->assertSame('rtc_channel', $this->refusal(fn () => $this->setLink($meeting)));
        $this->actingAs($this->admin)->getJson(route('staff.bookings.rtc', $meeting))->assertOk()
            ->assertJson(['channel' => 'rtc', 'fallback' => ['state' => 'ending', 'link_form_enabled' => false]]);

        // A second read less than two seconds later does not verify it.
        $this->at('06:20:01');
        $this->switchToLink($meeting)->assertStatus(202);

        $this->at('06:20:02');
        $this->switchToLink($meeting)->assertOk()->assertJson(['state' => 'ended', 'verified' => true]);
        $this->setLink($meeting);
        $this->actingAs($this->admin)->getJson(route('staff.bookings.rtc', $meeting))->assertJson(['channel' => 'link', 'fallback' => ['link_form_enabled' => true]]);

        // Audited once, with the actor and the reason. The booking, its time and its result are untouched.
        $audit = AuditLog::query()->where('action', AuditAction::MeetingSwitchedToLink)->sole();
        $this->assertSame([$this->admin->id, self::REASON, ['meeting_channel' => ['old' => 'rtc', 'new' => 'link']]], [$audit->actor_id, $audit->reason, $audit->changes]);
        $this->assertSame(['confirmed', '2026-12-06 07:00:00'], [$meeting->fresh()->status, $meeting->fresh()->ends_at->toDateTimeString()]);
        $this->assertSame(0, DB::table('session_results')->count());
    }

    public function test_the_switch_is_permanent_for_the_booking(): void
    {
        $meeting = $this->liveMeeting();
        $this->at('06:20:00');
        $this->switchToLink($meeting)->assertStatus(202);
        $this->at('06:20:03');
        $this->switchToLink($meeting)->assertOk();
        $this->setLink($meeting);

        // Repeated: reports the state, audits nothing more.
        $this->switchToLink($meeting)->assertOk()->assertJson(['state' => 'ended', 'verified' => true]);
        $this->assertSame(1, AuditLog::query()->where('action', AuditAction::MeetingSwitchedToLink)->count());
        // A reschedule removes the link (LNK-5) but never brings the meeting back to RTC.
        $this->travelTo('2026-12-04 06:00:00');
        app(BookingAdmin::class)->reschedule($this->admin, $meeting->id, $meeting->starts_at->addHours(3));
        $this->at('09:00:05');
        $this->assertSame('switched_to_link', $this->refusal(fn () => app(RtcJoin::class)->join($meeting->id, $this->patient, 'b', null, hash('sha256', 'n'))));
        $this->assertSame(1, BookingRtcSession::query()->where('booking_id', $meeting->id)->count());
        $this->actingAs($this->admin)->getJson(route('staff.bookings.rtc', $meeting))->assertJson(['channel' => 'link']);
        $this->switchToLink($meeting)->assertOk()->assertJson(['verified' => true]);
    }

    public function test_an_unverified_end_keeps_the_switch_blocked_and_both_channels_closed(): void
    {
        $meeting = $this->liveMeeting();
        $this->at('06:20:00');
        $this->media->down = true;

        $this->switchToLink($meeting)->assertStatus(409)->assertJson(['error' => 'end_unverified']);
        $this->at('06:20:05');
        $this->switchToLink($meeting)->assertStatus(409)->assertJson(['error' => 'end_unverified']);
        $this->assertSame('ending', $this->generationOf($meeting)->status);
        $this->assertSame('rtc_channel', $this->refusal(fn () => $this->setLink($meeting)));
        $this->assertSame('switched_to_link', $this->refusal(fn () => app(RtcJoin::class)->join($meeting->id, $this->patient, 'b', null, hash('sha256', 'n'))));
        $this->actingAs($this->admin)->getJson(route('staff.bookings.rtc', $meeting))->assertJson(['meeting' => ['end_unverified' => true], 'fallback' => ['link_form_enabled' => false]]);

        // The media server answers again: the enforcer completes it (VER-FI-06 at code level).
        $this->media->down = false;
        $this->at('06:20:20');
        app(RtcEnforcer::class)->run();
        $this->at('06:20:23');
        app(RtcEnforcer::class)->run();
        $this->assertSame('ended', $this->generationOf($meeting)->status);
        $this->setLink($meeting);
    }

    public function test_after_an_accepted_extension_the_link_stays_until_the_effective_end_and_capacity_stays_held(): void
    {
        $meeting = $this->liveMeeting();
        $this->at('06:56:00');
        app(RtcExtension::class)->extend($meeting->id, $this->guide, 15, (string) Str::uuid());

        // After the booking's own end, inside the extension: the switch is still possible (F-02).
        $this->at('07:05:00');
        $this->switchToLink($meeting)->assertStatus(202);
        $this->at('07:05:03');
        $this->switchToLink($meeting)->assertOk();
        $generation = $this->generationOf($meeting);
        $this->assertSame(['ended', '2026-12-06 07:15:00', null], [$generation->status, $generation->effective_ends_at->toDateTimeString(), $generation->capacity_released_at]);
        $this->setLink($meeting);

        $this->at('07:14:59');
        $this->actingAs($this->patient)->get(route('portal'))->assertOk()->assertSee(e(self::URL), false);
        $this->actingAs($this->guide)->get(route('staff.dashboard'))->assertOk()->assertSee(e(self::URL), false);
        $this->assertSame(0, app(RtcEnforcer::class)->releasePassedHolds());

        $this->at('07:15:00');
        $this->actingAs($this->patient)->get(route('portal'))->assertOk()->assertDontSee('SECRETTOKEN', false);
        $this->assertSame(1, app(RtcEnforcer::class)->releasePassedHolds());
        $this->assertSame('2026-12-06 07:00:00', $meeting->fresh()->ends_at->toDateTimeString());
    }

    public function test_a_meeting_already_ended_and_verified_is_switched_at_once_even_with_rtc_off(): void
    {
        $meeting = $this->liveMeeting();
        // The emergency switch ends the live meeting; the administrator then decides per booking (6.4).
        config(['anis_rtc.enabled' => false]);
        $this->at('06:10:00');
        app(RtcEnforcer::class)->run();
        $this->assertSame(['ended', 'rtc_disabled'], [$this->generationOf($meeting)->status, $this->generationOf($meeting)->end_reason]);

        $this->switchToLink($meeting)->assertOk()->assertJson(['state' => 'ended', 'verified' => true]);
        $closing = $this->generationOf($meeting);
        $this->assertSame([2, 'ended', 'switched_to_link', null], [$closing->generation, $closing->status, $closing->end_reason, $closing->room_created_at]);
        $this->setLink($meeting);
        $this->assertSame(1, AuditLog::query()->where('action', AuditAction::MeetingSwitchedToLink)->count());
    }

    public function test_the_switch_is_refused_for_a_booking_already_on_the_link_or_past_its_end(): void
    {
        $link = Booking::factory()->create(['service_id' => $this->service->id, 'reserved_provider_id' => $this->provider->id, 'user_id' => $this->patient->id,
            'status' => 'confirmed', 'confirmed_at' => now(), 'reference' => 'ANS-LINKONLY', 'assigned_at' => now(), 'is_demo' => true,
            'starts_at' => '2026-12-06 08:00:00', 'ends_at' => '2026-12-06 09:00:00', 'duration_minutes' => 60, 'buffer_minutes' => 10]);
        $this->switchToLink($link)->assertStatus(409)->assertJson(['error' => 'already_link']);

        $over = $this->meeting('06:00');
        $this->at('07:00:00');
        $this->switchToLink($over)->assertStatus(409)->assertJson(['error' => 'meeting_over']);
        $this->assertSame(0, AuditLog::query()->where('action', AuditAction::MeetingSwitchedToLink)->count());
    }

    public function test_only_an_administrator_reaches_the_meeting_card_and_its_actions(): void
    {
        $meeting = $this->liveMeeting();
        // The staff bookings group refuses them as it refuses every other booking action (role, then manage-bookings).
        foreach ([$this->guide, $this->patient] as $user) {
            foreach ([
                $this->actingAs($user)->getJson(route('staff.bookings.rtc', $meeting)),
                $this->actingAs($user)->postJson(route('staff.bookings.rtc.switch', $meeting), ['reason' => self::REASON, 'confirm_permanent' => true]),
                $this->actingAs($user)->postJson(route('staff.bookings.rtc.end', $meeting), ['reason' => self::REASON]),
            ] as $response) {
                $this->assertContains($response->status(), [302, 403]);
                $this->assertStringNotContainsString('"meeting"', $response->getContent());
            }
        }
        $this->assertSame('live', $this->generationOf($meeting)->status);
    }

    public function test_the_card_carries_no_identity_room_or_token(): void
    {
        $meeting = $this->liveMeeting();
        $generation = $this->generationOf($meeting);
        $body = $this->actingAs($this->admin)->getJson(route('staff.bookings.rtc', $meeting))->assertOk()
            ->assertJson(['channel' => 'rtc', 'meeting' => ['status' => 'live', 'connected_roles' => []], 'fallback' => ['available' => true]])
            ->assertHeader('Cache-Control', 'no-store, private')->getContent();

        foreach ([$generation->room_name, $generation->provider_identity, $generation->beneficiary_identity, 'eyJ'] as $secret) {
            $this->assertStringNotContainsString($secret, $body);
        }
    }

    public function test_an_administrator_ends_the_meeting_without_touching_the_booking(): void
    {
        $meeting = $this->liveMeeting();
        $this->at('06:30:00');
        $this->actingAs($this->admin)->postJson(route('staff.bookings.rtc.end', $meeting), ['reason' => 'x'])->assertStatus(422);

        $this->actingAs($this->admin)->postJson(route('staff.bookings.rtc.end', $meeting), ['reason' => self::REASON])->assertOk()->assertJson(['state' => 'ended', 'verified' => true]);
        $generation = $this->generationOf($meeting);
        $this->assertSame(['ended', 'admin', $this->admin->id], [$generation->status, $generation->end_reason, $generation->ended_by]);
        $this->assertSame(['admin'], DB::table('rtc_join_grants')->pluck('revoke_reason')->unique()->values()->all());
        $this->assertSame(self::REASON, AuditLog::query()->where('action', AuditAction::MeetingEndedByAdmin)->sole()->reason);
        $this->assertSame('confirmed', $meeting->fresh()->status);
        $this->assertSame(0, DB::table('session_results')->count());
        // Not revived by a join, and a second end has nothing to end.
        $this->assertSame('ended', $this->refusal(fn () => app(RtcJoin::class)->join($meeting->id, $this->guide, 'p', null, hash('sha256', 'n'))));
        $this->actingAs($this->admin)->postJson(route('staff.bookings.rtc.end', $meeting), ['reason' => self::REASON])->assertStatus(409)->assertJson(['error' => 'no_meeting']);
    }
}
