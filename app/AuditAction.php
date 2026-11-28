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
}
