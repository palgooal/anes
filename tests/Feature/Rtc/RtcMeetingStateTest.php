<?php

namespace Tests\Feature\Rtc;

use App\Models\Booking;
use App\Models\User;
use App\Services\Rtc\RtcActivation;
use App\Services\Rtc\RtcJoin;
use App\Services\Rtc\RtcMeetingState;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Tests\Support\RemovesRowsBlockingRollback;
use Tests\Support\RtcMeetingFixture;
use Tests\TestCase;

/**
 * B11 participant routes (CONTRACTS R1, R2, R6): the meeting page, the state the page reads, and a
 * voluntary leave. The role is derived on the server each time; nobody else learns that the booking
 * exists. In-memory media server only.
 */
class RtcMeetingStateTest extends TestCase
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

    /** Join and activate as $user in browser session $session; returns the join response. */
    private function connected(int $bookingId, User $user, string $session, string $sid): array
    {
        $joined = app(RtcJoin::class)->join($bookingId, $user, $session, null, hash('sha256', 'nonce-'.$session));
        $generation = $this->generationOf(Booking::query()->findOrFail($bookingId));
        $role = $user->is($this->guide) ? 'provider' : 'beneficiary';
        $this->media->connect($generation->mediaRoom(), app(RtcJoin::class)->identity($generation, $role), $sid, $joined['join_id']);
        app(RtcActivation::class)->activate($joined['join_id'], $user, $session, $sid);

        return $joined;
    }

    public function test_the_state_follows_the_meeting_for_each_participant(): void
    {
        $meeting = $this->meeting();
        $this->at('05:55:00');
        $this->actingAs($this->patient)->getJson(route('rtc.state', $meeting->id))->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJson(['channel' => 'rtc', 'role' => 'beneficiary', 'booking' => ['ends_at' => '2026-12-06T07:00:00Z', 'effective_ends_at' => '2026-12-06T07:00:00Z'],
                'meeting' => ['status' => 'provisioned', 'joinable_from' => '2026-12-06T06:00:00Z', 'device_check_from' => '2026-12-06T05:50:00Z']])
            ->assertJsonMissingPath('extension');

        $this->at('06:00:05');
        app(RtcJoin::class)->join($meeting->id, $this->guide, 'p', null, hash('sha256', 'nonce'));
        $this->at('06:56:00');
        $this->actingAs($this->guide)->getJson(route('rtc.state', $meeting->id))->assertOk()
            ->assertJson(['role' => 'provider', 'meeting' => ['status' => 'live'], 'extension' => ['available' => true, 'options' => [5, 10, 15], 'opens_at' => '2026-12-06T06:55:00Z']]);
        $this->at('06:54:00');
        $this->actingAs($this->guide)->getJson(route('rtc.state', $meeting->id))->assertJson(['extension' => ['available' => false, 'options' => []]]);
    }

    /**
     * RTC07-F3-OBS-01: R2 tells the page whether an extension is pending, confirmed or reverted, so
     * an unconfirmed one is never shown as in force. The values are those R5 writes (RtcExtension).
     */
    public function test_the_state_reports_the_extension_state(): void
    {
        $meeting = $this->meeting();
        $this->at('06:00:05');
        app(RtcJoin::class)->join($meeting->id, $this->guide, 'p', null, hash('sha256', 'nonce'));
        $generation = $this->generationOf($meeting);
        $this->at('06:56:00');

        $this->actingAs($this->patient)->getJson(route('rtc.state', $meeting->id))->assertOk()
            ->assertJsonPath('meeting.extension_state', null)
            ->assertJsonPath('meeting.extended_seconds', 0)
            ->assertJsonPath('meeting.effective_ends_at', '2026-12-06T07:00:00Z');

        $extended = $generation->scheduled_ends_at->addMinutes(10);
        foreach (['pending' => $extended, 'confirmed' => $extended, 'reverted' => $generation->scheduled_ends_at] as $state => $end) {
            $generation->forceFill(['effective_ends_at' => $end, 'extended_seconds' => 600, 'extension_state' => $state])->save();

            foreach ([$this->patient, $this->guide] as $participant) {
                $this->actingAs($participant)->getJson(route('rtc.state', $meeting->id))->assertOk()
                    ->assertJsonPath('booking.ends_at', '2026-12-06T07:00:00Z')
                    ->assertJsonPath('meeting.extension_state', $state)
                    ->assertJsonPath('meeting.extended_seconds', 600)
                    ->assertJsonPath('meeting.effective_ends_at', $end->format('Y-m-d\TH:i:s\Z'));
            }
        }
    }

    public function test_the_state_and_the_page_reveal_nothing_to_others_or_while_rtc_is_off(): void
    {
        $meeting = $this->meeting();
        $this->at('06:00:05');
        app(RtcJoin::class)->join($meeting->id, $this->guide, 'p', null, hash('sha256', 'nonce'));
        $generation = $this->generationOf($meeting);

        $stranger = User::factory()->patient()->create();
        $this->actingAs($stranger)->getJson(route('rtc.state', $meeting->id))->assertNotFound()->assertJson(['error' => 'not_found']);
        $this->actingAs($this->admin)->getJson(route('rtc.state', $meeting->id))->assertNotFound();
        $this->actingAs($stranger)->get(route('rtc.meeting', $meeting->id))->assertNotFound();
        $this->actingAs($stranger)->postJson(route('rtc.leave', $meeting->id))->assertNotFound();

        $body = $this->actingAs($this->patient)->getJson(route('rtc.state', $meeting->id))->assertOk()->getContent();
        foreach ([$generation->room_name, $generation->provider_identity, $generation->beneficiary_identity, 'eyJ', 'join_id'] as $secret) {
            $this->assertStringNotContainsString($secret, $body);
        }
        $page = $this->actingAs($this->patient)->get(route('rtc.meeting', $meeting->id))->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $this->assertStringNotContainsString($generation->room_name, $page->getContent());

        config(['anis_rtc.enabled' => false]);
        $this->actingAs($this->patient)->getJson(route('rtc.state', $meeting->id))->assertNotFound();
        $this->actingAs($this->patient)->get(route('rtc.meeting', $meeting->id))->assertNotFound();
    }

    public function test_after_a_switch_the_state_shows_the_link_channel_with_its_effective_end(): void
    {
        $meeting = $this->meeting();
        $generation = $this->generationOf($meeting);
        $generation->forceFill(['status' => 'ended', 'active_booking_id' => null, 'end_reason' => 'switched_to_link', 'end_claimed_at' => now(), 'end_verified_at' => now(),
            'effective_ends_at' => $generation->scheduled_ends_at->addMinutes(10), 'extended_seconds' => 600, 'extension_state' => 'confirmed'])->save();
        $this->at('07:05:00');

        $this->actingAs($this->patient)->getJson(route('rtc.state', $meeting->id))->assertOk()
            ->assertJson(['channel' => 'link', 'meeting' => null, 'booking' => ['effective_ends_at' => '2026-12-06T07:10:00Z']]);
    }

    public function test_leaving_revokes_only_the_callers_grant_and_keeps_the_room_for_the_other_party(): void
    {
        $meeting = $this->meeting();
        $this->at('06:00:05');
        $this->connected($meeting->id, $this->guide, 'p', 'PA_guide');
        $this->connected($meeting->id, $this->patient, 'b', 'PA_patient');
        $generation = $this->generationOf($meeting);
        $room = $generation->mediaRoom();

        $this->assertSame(['server_time', 'left'], array_keys($left = app(RtcMeetingState::class)->leave($meeting->id, $this->patient, 'b')));
        $this->assertTrue($left['left']);
        $this->assertSame([['beneficiary', 'left'], ['provider', null]], DB::table('rtc_join_grants')->orderBy('role')->get(['role', 'revoke_reason'])->map(fn ($grant) => [$grant->role, $grant->revoke_reason])->all());
        $this->assertSame([$generation->provider_identity], array_keys($this->media->rooms[$room]['participants']));
        $this->assertSame('live', $this->generationOf($meeting)->status);

        // Again, or from another browser session: nothing more to do.
        $this->assertFalse(app(RtcMeetingState::class)->leave($meeting->id, $this->patient, 'b')['left']);
        $this->assertFalse(app(RtcMeetingState::class)->leave($meeting->id, $this->guide, 'other')['left']);
        // The participant may join again afterwards.
        $this->assertSame('beneficiary', app(RtcJoin::class)->join($meeting->id, $this->patient, 'b', null, hash('sha256', 'again'))['role']);
    }
}
