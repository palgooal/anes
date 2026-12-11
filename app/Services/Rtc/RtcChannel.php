<?php

namespace App\Services\Rtc;

use App\DeliveryMethod;
use App\Models\Booking;
use App\Models\BookingRtcSession;
use App\ResolvedMeetingChannel;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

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
        if (DB::table('booking_meeting_links')->where('booking_id', $booking->id)->exists()) {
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
