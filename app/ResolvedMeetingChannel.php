<?php

namespace App;

/**
 * The meeting channel of one booking, as App\Services\Rtc\RtcChannel resolves it
 * (ANIS-RTC-005 6.3). It is derived on every read and never stored.
 */
enum ResolvedMeetingChannel: string
{
    case None = 'none';
    case Link = 'link';
    case RtcUnavailable = 'rtc_unavailable';
    case Rtc = 'rtc';
}
