<?php

namespace App\Services\Rtc;

use App\Models\Booking;
use App\Models\BookingRtcSession;
use App\Models\RtcJoinGrant;
use App\Models\User;
use App\ResolvedMeetingChannel;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use SensitiveParameter;

/**
 * A participant's view of a booking's meeting (CONTRACTS R1, R2, R6). The role is derived again on
 * every request from the accounts (RtcAccess); a caller with no role gets not_found, so the existence
 * of bookings is not revealed. Nothing here creates a room, a grant or a generation: R2 and R1 only
 * read, and R6 only revokes. The page's countdown uses server_time and effective_ends_at (10.4).
 */
class RtcMeetingState
{
    /** The page offers the device check this long before the start (CONTRACTS 3.1). */
    public const DEVICE_CHECK_SECONDS = 600;

    public function __construct(private RtcAccess $access, private RtcChannel $channel, private RtcJoin $join, private RtcProvider $provider, private RtcEventLog $events) {}

    /**
     * R2.
     *
     * @return array<string, mixed>
     */
    public function state(int $bookingId, User $user): array
    {
        if (! config('anis_rtc.enabled')) {
            throw new RtcRefused('not_found');
        }
        [$role, $booking, $channel, $latest] = DB::transaction(function () use ($bookingId, $user) {
            $found = $this->access->lockParticipants($bookingId, $user) ?? throw new RtcRefused('not_found');
            $booking = Booking::query()->whereKey($bookingId)->sharedLock()->firstOrFail();
            $role = $this->access->role($booking, $found, $user) ?? throw new RtcRefused('not_found');
            $latest = BookingRtcSession::query()->where('booking_id', $booking->id)->orderByDesc('generation')->sharedLock()->first();

            return [$role, $booking, $this->channel->resolve($booking), $latest];
        });
        $now = CarbonImmutable::now('UTC');
        $format = fn (?CarbonImmutable $at) => $at?->format('Y-m-d\TH:i:s\Z');
        // The end the page shows: an accepted extension while its capacity is held, or the effective
        // end of a meeting switched to the external link (F-02); otherwise ends_at.
        $extended = $latest !== null && $latest->extended_seconds > 0 && $latest->capacity_released_at === null && $latest->effective_ends_at > $booking->ends_at;
        $shownEnd = $extended ? $latest->effective_ends_at : $booking->meetingEndsAt();
        // A generation that ended for a booking change is followed by a new one on the next join (VER-BE-07).
        $current = $latest !== null && ! ($latest->status === 'ended' && in_array($latest->end_reason, RtcJoin::REPROVISIONED_AFTER, true)) ? $latest : null;

        $meeting = match ($channel) {
            ResolvedMeetingChannel::Rtc => [
                'status' => $current?->status ?? 'none',
                'mode' => $current?->mode ?? 'video',
                'effective_ends_at' => $format($current?->effective_ends_at ?? $booking->ends_at),
                'extended_seconds' => $current?->extended_seconds ?? 0,
                // RTC07-F3-OBS-01: an extension counts on the page only once confirmed (CONTRACTS 3.1).
                'extension_state' => $current?->extension_state,
                'end_reason' => $current?->status === 'ended' || $current?->status === 'ending' ? $current->end_reason : null,
                'joinable_from' => $format($booking->starts_at),
                'device_check_from' => $format($booking->starts_at->subSeconds(self::DEVICE_CHECK_SECONDS)),
            ],
            ResolvedMeetingChannel::RtcUnavailable => ['status' => $current?->status ?? 'none'],
            default => null,
        };
        $state = [
            'server_time' => $now->format('Y-m-d\TH:i:s.v\Z'),
            'channel' => $channel->value,
            'role' => $role,
            'booking' => ['starts_at' => $format($booking->starts_at), 'ends_at' => $format($booking->ends_at), 'effective_ends_at' => $format($shownEnd)],
            'meeting' => $meeting,
        ];
        if ($role === 'provider') {
            $state['extension'] = $this->extensionOffer($channel, $current, $now);
        }

        return $state;
    }

    /**
     * R6: the caller leaves. Their own grants for the meeting (this browser session) are revoked and
     * their connection removed; the room stays for the other party. Leaving again does nothing.
     *
     * @return array{server_time: string, left: bool}
     */
    public function leave(int $bookingId, User $user, #[SensitiveParameter] string $sessionId): array
    {
        if (! config('anis_rtc.enabled')) {
            throw new RtcRefused('not_found');
        }
        $left = DB::transaction(function () use ($bookingId, $user, $sessionId) {
            $found = $this->access->lockParticipants($bookingId, $user) ?? throw new RtcRefused('not_found');
            $booking = Booking::query()->whereKey($bookingId)->lockForUpdate()->firstOrFail();
            $role = $this->access->role($booking, $found, $user) ?? throw new RtcRefused('not_found');
            $generation = BookingRtcSession::query()->where('active_booking_id', $booking->id)->lockForUpdate()->first();
            if ($generation === null) {
                return null;
            }
            $grants = RtcJoinGrant::query()->where('booking_rtc_session_id', $generation->id)->where('role', $role)->where('user_id', $user->id)
                ->where('browser_session_hash', RtcGrantSecrets::sessionHash($sessionId))->whereNull('revoked_at')->lockForUpdate()->get();
            if ($grants->isEmpty()) {
                return null;
            }
            RtcJoinGrant::query()->whereKey($grants->modelKeys())->update(['revoked_at' => CarbonImmutable::now('UTC'), 'revoke_reason' => 'left', 'live_key' => null]);
            $this->events->record($generation->id, 'app', 'grant_revoked', $user->id, $role, ['reason' => 'left']);

            return ['generation' => $generation, 'role' => $role, 'activated' => $grants->whereNotNull('activated_at')->isNotEmpty()];
        });
        if ($left !== null && $left['activated'] && $left['generation']->room_created_at !== null) {
            // After commit: the admission check refuses the revoked grant from now on, so the removed
            // connection cannot sign in again with it.
            $this->provider->removeParticipant($left['generation']->mediaRoom(), $this->join->identity($left['generation'], $left['role']));
        }

        return ['server_time' => CarbonImmutable::now('UTC')->format('Y-m-d\TH:i:s.v\Z'), 'left' => $left !== null];
    }

    /** @return array{available: bool, options: list<int>, opens_at: ?string} */
    private function extensionOffer(ResolvedMeetingChannel $channel, ?BookingRtcSession $generation, CarbonImmutable $now): array
    {
        if ($channel !== ResolvedMeetingChannel::Rtc || $generation === null || $generation->status !== 'live') {
            return ['available' => false, 'options' => [], 'opens_at' => null];
        }
        $opensAt = $generation->effective_ends_at->subSeconds(RtcExtension::WINDOW_SECONDS);
        // Advisory only: R5 decides again under lock (CONTRACTS 3.1).
        $available = $generation->extension_state === null && $generation->extended_seconds === 0
            && $now >= $opensAt && $now->getTimestamp() < $generation->effective_ends_at->getTimestamp() - RtcExtension::CONFIRM_MARGIN_SECONDS;

        return ['available' => $available, 'options' => $available ? RtcExtension::ALLOWED_MINUTES : [], 'opens_at' => $opensAt->format('Y-m-d\TH:i:s\Z')];
    }
}
