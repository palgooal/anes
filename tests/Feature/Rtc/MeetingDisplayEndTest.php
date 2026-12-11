<?php

namespace Tests\Feature\Rtc;

use App\Models\Booking;
use App\Models\BookingRtcSession;
use App\Services\Booking\BookingAdmin;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Testing\TestResponse;
use Tests\Support\RemovesRowsBlockingRollback;
use Tests\Support\RtcMeetingFixture;
use Tests\TestCase;

/**
 * B8, F-02 (VER-BE-25): after a switch to the external link with an accepted extension, both
 * panels show the link until the meeting's effective end, then hide it. Nothing else of LNK moves:
 * a booking without that state still ends at ends_at, and the removal hooks stay as they are.
 */
class MeetingDisplayEndTest extends TestCase
{
    use DatabaseMigrations;
    use RemovesRowsBlockingRollback;
    use RtcMeetingFixture;

    private const URL = 'https://meet.example.test/room-41?pwd=SECRETTOKEN';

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

    /** A meeting extended by 15 minutes, then switched to the external link, with the link stored. */
    private function switchedAfterExtension(string $start = '06:00', int $extendedSeconds = 900): Booking
    {
        $meeting = $this->meeting($start);
        $generation = $this->generationOf($meeting);
        $generation->forceFill([
            'status' => 'ended', 'active_booking_id' => null, 'end_reason' => 'switched_to_link', 'end_claimed_at' => now(), 'end_verified_at' => now(),
            'effective_ends_at' => $generation->scheduled_ends_at->addSeconds($extendedSeconds), 'extended_seconds' => $extendedSeconds,
            'extension_state' => $extendedSeconds > 0 ? 'confirmed' : null, 'room_created_at' => now(),
        ])->save();
        $this->at('06:30');
        app(BookingAdmin::class)->setMeetingLink($this->admin, $meeting->id, self::URL);

        return $meeting;
    }

    /** @return list<TestResponse> */
    private function panels(): array
    {
        return [
            $this->actingAs($this->guide)->get(route('staff.dashboard'))->assertOk(),
            $this->actingAs($this->patient)->get(route('portal'))->assertOk(),
            $this->actingAs($this->patient)->get(route('portal.bookings'))->assertOk(),
        ];
    }

    public function test_both_panels_show_the_link_until_the_effective_end_then_hide_it(): void
    {
        $meeting = $this->switchedAfterExtension();

        $this->at('07:14:59');
        foreach ($this->panels() as $page) {
            $page->assertSee('انضم إلى الجلسة');
            $this->assertStringContainsString(e(self::URL), $page->getContent());
        }
        $this->assertTrue($meeting->fresh()->acceptsMeetingLink());
        $this->assertSame('2026-12-06 07:15:00', $meeting->fresh()->meetingEndsAt()->toDateTimeString());

        $this->at('07:15:00');
        foreach ($this->panels() as $page) {
            $page->assertDontSee('SECRETTOKEN', false)->assertDontSee('انضم إلى الجلسة');
        }
        // The booking itself never moved.
        $this->assertSame(['2026-12-06 07:00:00', 'confirmed'], [$meeting->fresh()->ends_at->toDateTimeString(), $meeting->fresh()->status]);
    }

    public function test_without_an_accepted_extension_or_after_a_time_change_the_link_ends_at_ends_at(): void
    {
        $plain = $this->switchedAfterExtension('06:00', 0);
        $this->assertSame('2026-12-06 07:00:00', $plain->fresh()->meetingEndsAt()->toDateTimeString());

        // A switched meeting whose booking time changed since: the earlier meeting's end no longer applies.
        $moved = $this->switchedAfterExtension('08:00');
        Booking::query()->whereKey($moved->id)->update(['starts_at' => '2026-12-06 08:30:00', 'ends_at' => '2026-12-06 09:30:00']);
        $this->assertSame('2026-12-06 09:30:00', $moved->fresh()->meetingEndsAt()->toDateTimeString());

        // A link booking with no meeting row, and an RTC meeting ended for another reason.
        $link = $this->meeting('10:00');
        BookingRtcSession::query()->where('booking_id', $link->id)->delete();
        $deadline = $this->meeting('11:00', [], ['status' => 'ended', 'active_booking_id' => null, 'end_reason' => 'deadline', 'effective_ends_at' => '2026-12-06 12:15:00', 'extended_seconds' => 900]);
        foreach ([$link, $deadline] as $booking) {
            $this->assertTrue($booking->fresh()->meetingEndsAt()->equalTo($booking->ends_at));
        }
    }

    public function test_the_query_scopes_follow_the_same_end(): void
    {
        $meeting = $this->switchedAfterExtension();
        $plain = $this->switchedAfterExtension('06:00', 0);
        $this->at('07:05');

        $this->assertSame([$meeting->id], Booking::query()->meetingNotOver(now()->toImmutable())->whereIn('id', [$meeting->id, $plain->id])->pluck('id')->all());
        $meeting->meetingLink()->delete();
        $this->assertSame([$meeting->id], Booking::query()->awaitingMeetingLink(now()->toImmutable())->pluck('id')->all());
    }

    public function test_the_removal_hooks_still_remove_the_link(): void
    {
        $meeting = $this->switchedAfterExtension('08:00');
        $this->at('07:30');

        app(BookingAdmin::class)->cancel($this->admin, $meeting->id, 'سبب الاختبار', true);

        $this->assertNull($meeting->fresh()->meetingLink);
    }
}
