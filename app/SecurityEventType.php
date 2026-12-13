<?php

namespace App;

/**
 * What the minimal security log records (DEC-AUTH-008).
 */
enum SecurityEventType: string
{
    case StaffPasswordFailed = 'staff.password_failed';
    case StaffSignedIn = 'staff.signed_in';
    case BeneficiarySignedIn = 'beneficiary.signed_in';
    case CodeIssued = 'code.issued';
    case CodeRefused = 'code.refused';
    case CodeKilled = 'code.killed';
    case CodeLocked = 'code.locked';
    case TrustGranted = 'trust.granted';
    case TrustUsed = 'trust.used';
    case AccessRevoked = 'access.revoked';
    case AccountCreated = 'account.created';
    case AccountStatusChanged = 'account.status_changed';
    case PhoneChangeRequested = 'phone_change.requested';
    case PhoneChangeApproved = 'phone_change.approved';
    case PhoneChangeCancelled = 'phone_change.cancelled';
    case PhoneChangeCompleted = 'phone_change.completed';
    case StaffPhoneChanged = 'staff.phone_changed';
}
