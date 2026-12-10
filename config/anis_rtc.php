<?php

/*
| Integrated meetings (docs/rtc/05-integration/ANIS-RTC-005.md section 6.2).
|
| RTC_ENABLED is the technical switch (N-01-C01, C-01-C04). It is a deployment
| setting, never editable from the panel, and it is false by default. While it is
| false the central setting (rtc_settings) is neither read nor locked, no booking
| is pinned to RTC, and pinned bookings resolve to "rtc_unavailable".
*/

return [

    'enabled' => (bool) env('RTC_ENABLED', false),

];
