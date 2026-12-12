<?php

namespace App\Services\Rtc;

use App\DeliveryMethod;
use App\Models\Booking;
use App\Models\BookingRtcSession;
use App\ResolvedMeetingChannel;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use LogicException;

/**
 * The meeting channel of one booking (ANIS-RTC-005 6.3), resolved on the server on every read.
 * It never reads the central setting: only the booking's own pin and the technical switch,
 * so no later setting change, and no unreadable setting, can change a booking's channel.
 */
class RtcChannel
{
    public function __construct(private RtcChannelSetting $setting) {}

    /**
     * With $lock the latest generation is read FOR UPDATE: callers that hold the booking lock and
     * then act on the channel (the LNK guard, ensure()) read it current (DATABASE 5.4, N-04-C04).
     */
    public function resolve(Booking $booking, bool $lock = false): ResolvedMeetingChannel
    {
        $latest = BookingRtcSession::query()->where('booking_id', $booking->id)->orderByDesc('generation')->when($lock, fn ($query) => $query->lockForUpdate())->first();

        return $this->decide($booking, $latest, fn (): bool => DB::table('booking_meeting_links')->where('booking_id', $booking->id)->exists());
    }

    /**
     * The same rules for lists, with no query per booking (RTC07-F4, owner 2026-12-12): the booking
     * carries latestRtcSession, and either meetingLink or the meeting_link_exists attribute of
     * withExists('meetingLink'). Display only: callers that act on the channel use resolve().
     */
    public function resolveLoaded(Booking $booking): ResolvedMeetingChannel
    {
        if (! $booking->relationLoaded('latestRtcSession')) {
            throw new LogicException('Eager-load latestRtcSession before resolving a list.');
        }
        $exists = $booking->getAttribute('meeting_link_exists');
        if ($exists === null && ! $booking->relationLoaded('meetingLink')) {
            throw new LogicException('Eager-load meetingLink, or withExists(\'meetingLink\'), before resolving a list.');
        }

        return $this->decide($booking, $booking->latestRtcSession, fn (): bool => $exists !== null ? (bool) $exists : $booking->meetingLink !== null);
    }

    /**
     * resolveLoaded() for every booking of a list, keyed by booking id.
     *
     * @param  iterable<Booking>  $bookings
     * @return array<int, ResolvedMeetingChannel>
     */
    public function forList(iterable $bookings): array
    {
        $channels = [];
        foreach ($bookings as $booking) {
            $channels[$booking->id] = $this->resolveLoaded($booking);
        }

        return $channels;
    }

    /**
     * @param  Closure(): bool  $hasLink  read only when rule 3 is reached
     */
    private function decide(Booking $booking, ?BookingRtcSession $latest, Closure $hasLink): ResolvedMeetingChannel
    {
        // The effective end: an extension counts while its capacity is not released (DATABASE 6.1).
        $extended = $latest !== null && $latest->extended_seconds > 0 && $latest->capacity_released_at === null;
        $end = $extended && $latest->effective_ends_at > $booking->ends_at ? $latest->effective_ends_at : $booking->ends_at;

        // 1. In person, not confirmed, or past its effective end.
        if ($booking->delivery_method !== DeliveryMethod::Remote || $booking->status !== 'confirmed' || CarbonImmutable::now('UTC') >= $end) {
            return ResolvedMeetingChannel::None;
        }
        // 2. No generation row: pinned to the external link (N-02-C02).
        if ($latest === null) {
            return ResolvedMeetingChannel::Link;
        }
        // 3. Defensive: the LNK guard prevents a link on a pinned booking. The link is kept (N-02-C03, C07).
        if ($hasLink()) {
            Log::alert('rtc_channel_integrity: a booking pinned to integrated meetings has an external link.', ['booking_id' => $booking->id]);

            return ResolvedMeetingChannel::Link;
        }
        // 4. Switched to the external link: permanent (N-04-C05).
        if ($latest->status === 'ended' && $latest->end_reason === 'switched_to_link') {
            return ResolvedMeetingChannel::Link;
        }
        // 5. Technical switch off (6.4).
        if (! $this->setting->enabled()) {
            return ResolvedMeetingChannel::RtcUnavailable;
        }

        return ResolvedMeetingChannel::Rtc;
    }
}
