<?php

namespace App\Services\Rtc;

use App\Models\Booking;
use App\Models\BookingRtcSession;
use App\Models\User;
use App\ResolvedMeetingChannel;
use App\Services\Booking\BookingAdmin;
use App\Services\Booking\BookingRefused;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The administrator's side of a booking's meeting (CONTRACTS R9, R10, R11; ANIS-RTC-005 11). The
 * claim is made by BookingAdmin in the booking's lock order; after its commit, outside any
 * transaction, the enforcer's close deletes the room and verifies it absent. A sent delete is never
 * reported as verified: a switch to the external link is verified by two absent reads at least two
 * seconds apart (N-04-C02), so the first answer is usually "ending" and a later one "ended". The
 * enforcer worker completes it as well. These operations stay available while RTC_ENABLED is
 * false: the administrator decides per booking then (6.4).
 */
class RtcFallback
{
    public function __construct(private BookingAdmin $bookings, private RtcEnforcer $enforcer, private RtcChannel $channel) {}

    /**
     * R10. Refusals come as BookingRefused (confirm_permanent, reason, already_link, meeting_over,
     * end_unverified, status, forbidden).
     *
     * @return array{state: 'ending'|'ended', verified: bool}
     */
    public function switchToLink(User $actor, int $bookingId, ?string $reason, bool $confirmed): array
    {
        $outcome = $this->bookings->switchToLink($actor, $bookingId, $reason, $confirmed);
        if (in_array($outcome, ['closed', 'switched'], true)) {
            return ['state' => 'ended', 'verified' => true];
        }

        return $this->verify($bookingId);
    }

    /**
     * R9: end now, then one attempt to delete and verify the room.
     *
     * @return array{state: 'ending'|'ended', verified: bool}
     */
    public function endMeeting(User $actor, int $bookingId, ?string $reason): array
    {
        $this->bookings->endMeeting($actor, $bookingId, $reason);
        $generation = $this->latest($bookingId);
        if ($generation->status === 'ending') {
            $this->enforcer->close($generation);
            $generation->refresh();
        }

        return ['state' => $generation->status === 'ended' ? 'ended' : 'ending', 'verified' => $generation->status === 'ended'];
    }

    /**
     * R11: the administrator's card. No media, no identity, no token: the channel, the meeting's
     * state and times, which roles hold an activated connection, and whether the fallback and the
     * link form are open.
     *
     * @return array<string, mixed>
     */
    public function adminState(Booking $booking): array
    {
        $channel = $this->channel->resolve($booking);
        $generation = $this->latest($booking->id);
        $now = CarbonImmutable::now('UTC');
        $switch = $generation?->end_reason === 'switched_to_link';
        $unverified = $generation !== null && $generation->status === 'ending' && $this->lastUnverified($generation) !== null;

        return [
            'server_time' => $now->format('Y-m-d\TH:i:s.v\Z'),
            'channel' => $channel->value,
            'meeting' => $generation === null ? null : [
                'generation' => $generation->generation,
                'status' => $generation->status,
                'end_reason' => $generation->end_reason,
                'effective_ends_at' => $generation->effective_ends_at->format('Y-m-d\TH:i:s\Z'),
                'extended_seconds' => $generation->extended_seconds,
                'end_claimed_at' => $generation->end_claimed_at?->format('Y-m-d\TH:i:s\Z'),
                'end_verified_at' => $generation->end_verified_at?->format('Y-m-d\TH:i:s\Z'),
                'end_unverified' => $unverified,
                'connected_roles' => DB::table('rtc_join_grants')->where('booking_rtc_session_id', $generation->id)
                    ->whereNull('revoked_at')->whereNotNull('activated_at')->orderBy('role')->distinct()->pluck('role')->all(),
            ],
            'fallback' => [
                'available' => in_array($channel, [ResolvedMeetingChannel::Rtc, ResolvedMeetingChannel::RtcUnavailable], true) && ! ($generation?->status === 'ending'),
                'state' => $switch ? ($generation->status === 'ended' ? 'ended' : 'ending') : null,
                // The LNK form opens only once the switch is verified (N-04-C02, C04).
                'link_form_enabled' => $channel === ResolvedMeetingChannel::Link,
            ],
        ];
    }

    /** @return array{state: 'ending'|'ended', verified: bool} */
    private function verify(int $bookingId): array
    {
        $generation = $this->latest($bookingId);
        if ($generation->status === 'ending') {
            $this->enforcer->close($generation);
            $generation->refresh();
        }
        if ($generation->status === 'ended') {
            return ['state' => 'ended', 'verified' => true];
        }
        if ($this->lastUnverified($generation) !== null) {
            throw new BookingRefused('end_unverified');
        }

        return ['state' => 'ending', 'verified' => false];
    }

    /**
     * The last failed verification of this end, when it is newer than the last absent read: the
     * media server did not confirm the room gone, so the fallback stays blocked (RTC-FR-13).
     */
    private function lastUnverified(BookingRtcSession $generation): ?string
    {
        $events = fn (string $event) => DB::table('rtc_session_events')->where('booking_rtc_session_id', $generation->id)->where('event', $event)
            ->where('occurred_at', '>=', $generation->end_claimed_at)->max('occurred_at');
        $failed = $events('end_unverified');
        $absent = $events('room_absent');

        return $failed !== null && ($absent === null || $failed >= $absent) ? $failed : null;
    }

    private function latest(int $bookingId): ?BookingRtcSession
    {
        return BookingRtcSession::query()->where('booking_id', $bookingId)->orderByDesc('generation')->first();
    }
}
