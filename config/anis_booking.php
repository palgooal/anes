<?php

/*
| Availability and booking options (docs/02-requirements/ANIS-AVAILABILITY-001.md
| section 11, docs/03-design/ANIS-BOOKING-ENGINE-001.md section 6).
|
| The operational values are the owner's provisional values (P2-D04, DLV-D03),
| pending the association's approval (SCOPE-PND-18). They are set here, not in the
| admin panel.
*/

return [

    // P2-D07: the business time zone for weekly rules and local dates. Instants are
    // stored in UTC.
    'business_timezone' => env('ANIS_BUSINESS_TIMEZONE', 'Asia/Riyadh'),

    // P2-D04 (AVL section 11). Checked where they are used; a value out of range
    // fails closed instead of falling back to the default (AVL-FR-24).
    'slot_interval' => (int) env('ANIS_SLOT_INTERVAL', 30),
    'buffer_minutes' => (int) env('ANIS_BUFFER_MINUTES', 10),
    'lead_minutes' => (int) env('ANIS_LEAD_MINUTES', 240),
    'horizon_days' => (int) env('ANIS_HORIZON_DAYS', 30),

    // DLV-D03: provisional, not the association's final value (CNF-DEV-09).
    'hold_minutes' => (int) env('ANIS_HOLD_MINUTES', 5),

    // Bookings switch (BKE-FR-28): off, demo or live. Anything but "off" counts as
    // enabled. It never opens the gate on its own (AVL-FR-18 and 19).
    'mode' => env('ANIS_BOOKING_MODE', 'off'),

    // Real operation ("live") stays closed until the owner approves it after BKE-EXT-01,
    // the backups (DLV-D08) and the MariaDB 11.4 test (SIM-D07). Deliberately not read
    // from the environment: approving it is a reviewed change of this line.
    'live_approved' => false,

    // Demo mode separates bookings and their messages. It does not isolate the rest of the
    // system (accounts, login codes, stored data): a demonstration needs its own database
    // with fictitious data, and authorised numbers only.
    // Demo mode (DLV-D12): the only numbers that may book, international digits, comma separated.
    'demo_phones' => array_values(array_filter(array_map('trim', explode(',', (string) env('ANIS_BOOKING_DEMO_PHONES', ''))))),

    // Local fallback demonstration without Meta (DemoCodeFile): local environment, "log"
    // driver, demo mode, listed numbers and the dedicated demo database only. Needs
    // php artisan schedule:work.
    'demo_code_file' => (bool) env('ANIS_BOOKING_DEMO_CODE_FILE', false),

    // Approved Utility template of the confirmation notice (BKE-EXT-02). Empty: the
    // notice is recorded as failed and nothing is sent; the booking is unaffected.
    'confirmation_template' => env('ANIS_BOOKING_CONFIRMATION_TEMPLATE', ''),
    'confirmation_template_language' => env('ANIS_BOOKING_CONFIRMATION_TEMPLATE_LANGUAGE', 'ar'),

    // Session lock wait for availability and booking writes (MySQL and MariaDB).
    'lock_wait_seconds' => (int) env('ANIS_BOOKING_LOCK_WAIT_SECONDS', 5),

];
