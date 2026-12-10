<?php

namespace App;

/**
 * What an audit log entry is about. Stored as a plain string, not as an
 * Eloquent morph type, so the application's morph map is left untouched.
 */
enum AuditSubject: string
{
    case Service = 'service';
    case ServiceProvider = 'service_provider';
    case ServiceEligibility = 'service_eligibility';
    case AvailabilityRule = 'availability_rule';
    case AvailabilityBlock = 'availability_block';
    case Booking = 'booking';
    // The session result of a booking: subject_id is the booking's id (SR-4).
    case SessionResult = 'session_result';
    // The single central meeting-channel row (ANIS-RTC-005-DATABASE 3.4).
    case RtcSettings = 'rtc_settings';
}
