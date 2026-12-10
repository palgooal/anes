<?php

namespace App;

/**
 * The central default meeting channel stored in rtc_settings (ANIS-RTC-005 6.2, C-01).
 * Only these two values are valid; anything else read from the row counts as unreadable.
 */
enum MeetingChannel: string
{
    case Link = 'link';
    case Rtc = 'rtc';
}
