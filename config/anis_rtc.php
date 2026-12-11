<?php

/*
| Integrated meetings (docs/rtc/05-integration/ANIS-RTC-005.md section 6.2).
|
| RTC_ENABLED is the technical switch (N-01-C01, C-01-C04). It is a deployment
| setting, never editable from the panel, and it is false by default. While it is
| false the central setting (rtc_settings) is neither read nor locked, no booking
| is pinned to RTC, and pinned bookings resolve to "rtc_unavailable".
|
| The media server (ANIS-RTC-005 section 9): its HTTP API on loopback and its key
| pair, and the separate key that signs deadline records (RTC-DEC-17). Secrets come
| from the environment only; none has a default, and none is ever returned by an
| endpoint (N-01-C08) or written to a log.
*/

return [

    'enabled' => (bool) env('RTC_ENABLED', false),

    'livekit' => [
        'url' => env('RTC_LIVEKIT_URL', 'http://127.0.0.1:7880'),
        'api_key' => env('RTC_LIVEKIT_API_KEY'),
        'api_secret' => env('RTC_LIVEKIT_API_SECRET'),
    ],

    'deadline_key' => env('RTC_DEADLINE_KEY'),

    /*
    | Host names (D-04, CT-01-C13): the ANIS site, the signalling host and the TURN host.
    | They must share one registered domain; the final names need separate approval, so
    | none has a default. The admission cookie is issued by the rtc host only (CT-01).
    */
    'hosts' => [
        'anis' => env('RTC_HOST_ANIS'),
        'rtc' => env('RTC_HOST_RTC'),
        'turn' => env('RTC_HOST_TURN'),
    ],

    /** Lifetime of the one-time exchange code, in seconds (CT-01-C02: at most 30). */
    'exchange_seconds' => 30,

    /** Connect window of a grant and lifetime of its connect token, in seconds (DATABASE 3.2). */
    'connect_seconds' => 60,

];
