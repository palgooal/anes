<?php

namespace App;

/**
 * Operations recorded in the operational audit log (ANIS-DEV-DEC-006, SVC-FR-80).
 */
enum AuditAction: string
{
    case ServiceCreated = 'service.created';
    case ServiceUpdated = 'service.updated';
    case ServiceActivated = 'service.activated';
    case ServiceDeactivated = 'service.deactivated';
    case ServiceReordered = 'service.reordered';
    case ProviderCreated = 'provider.created';
    case ProviderUpdated = 'provider.updated';
    case EligibilityGranted = 'eligibility.granted';
    case EligibilityRevoked = 'eligibility.revoked';
    case AvailabilityRuleCreated = 'availability_rule.created';
    case AvailabilityRuleUpdated = 'availability_rule.updated';
    case AvailabilityRuleDeleted = 'availability_rule.deleted';
    case AvailabilityBlockCreated = 'availability_block.created';
    case AvailabilityBlockUpdated = 'availability_block.updated';
    case AvailabilityBlockDeleted = 'availability_block.deleted';
    case BookingAssigned = 'booking.assigned';
    case BookingReassigned = 'booking.reassigned';
    case BookingRescheduled = 'booking.rescheduled';
    case BookingCancelled = 'booking.cancelled';
    case BookingException24h = 'booking.exception_24h';
    case BookingCompleted = 'booking.completed';
    case BookingNoShow = 'booking.no_show';
    case BookingConfirmationResent = 'booking.confirmation_resent';
    case BookingReminded = 'booking.reminded';
    case BookingCreatedByStaff = 'booking.created_by_staff';
    case BookingMeetingLinkSet = 'booking.meeting_link_set';
    case BookingMeetingLinkReplaced = 'booking.meeting_link_replaced';
    case BookingMeetingLinkRemoved = 'booking.meeting_link_removed';
    case SessionResultRecorded = 'session_result.recorded';
    case SessionCorrectionRequested = 'session_result.correction_requested';
    case SessionReviewOpened = 'session_result.review_opened';
    case SessionCorrectionApproved = 'session_result.correction_approved';
    case SessionReviewRejected = 'session_result.review_rejected';
    case SessionResultViewed = 'session_result.viewed';
    // Accounts (DEC-AUTH-006, beneficiary accounts screen). A number is recorded by its
    // last two digits only.
    case AccountCreated = 'account.created';
    case AccountStatusChanged = 'account.status_changed';
    case PhoneChangeRequested = 'account.phone_change_requested';
    case PhoneChangeApproved = 'account.phone_change_approved';
    case PhoneChangeCancelled = 'account.phone_change_cancelled';
    case PhoneChangeCompleted = 'account.phone_change_completed';
    case StaffPhoneChanged = 'account.staff_phone_changed';
}
