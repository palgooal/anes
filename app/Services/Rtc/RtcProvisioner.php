<?php

namespace App\Services\Rtc;

use App\DeliveryMethod;
use App\MeetingChannel;
use App\Models\Booking;
use App\Models\BookingRtcSession;
use Illuminate\Support\Facades\Log;

/**
 * The channel pin written by the transaction that confirms a booking (ANIS-RTC-005 6.3, N-02).
 * BookingService::confirm() and BookingAdmin::createForBeneficiary() read the channel at step 6a
 * of the lock order (after closures, before bookings) and pin after the booking is saved, so
 * the RTC row is written after the booking lock (DATABASE 5.2). Generation 1 is inserted only
 * when the effective default is "rtc" and the booking is remote; no row means "link". There is
 * no network call. A failing insert is not caught: the whole confirmation rolls back.
 */
class RtcProvisioner
{
    public function __construct(private RtcChannelSetting $setting) {}

    /**
     * Step 6a: "link" while RTC_ENABLED is false (the row is neither read nor locked);
     * otherwise the row read under a shared lock; null when the row is unreadable.
     */
    public function channelForConfirmation(): ?MeetingChannel
    {
        return $this->setting->forConfirmation();
    }

    /**
     * Pin the booking just confirmed in the current transaction. An unreadable setting
     * confirms on "link" and is reported as critical with the booking id only (C-01-C11).
     */
    public function pin(Booking $booking, ?MeetingChannel $channel): void
    {
        if ($channel === null) {
            Log::critical('rtc_setting_unreadable', ['booking_id' => $booking->id]);

            return;
        }
        if ($channel !== MeetingChannel::Rtc || $booking->delivery_method !== DeliveryMethod::Remote || $booking->status !== 'confirmed') {
            return;
        }

        (new BookingRtcSession)->forceFill([
            'booking_id' => $booking->id,
            'generation' => 1,
            'active_booking_id' => $booking->id,
            // Random values with no personal data (D-08).
            'room_name' => bin2hex(random_bytes(16)),
            'provider_identity' => bin2hex(random_bytes(12)),
            'beneficiary_identity' => bin2hex(random_bytes(12)),
            'mode' => 'video',
            'status' => 'provisioned',
            'scheduled_ends_at' => $booking->ends_at,
            'effective_ends_at' => $booking->ends_at,
        ])->saveOrFail();
    }
}
