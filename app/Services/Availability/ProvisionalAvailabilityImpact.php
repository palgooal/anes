<?php

namespace App\Services\Availability;

/**
 * Phase 2's impact check (AVL-FR-17): there are no bookings, so nothing is
 * affected. It says it is provisional, which keeps the booking gate closed
 * (AVL-FR-18) and, if bookings are switched on anyway, refuses every
 * availability write (AVL-FR-23).
 */
class ProvisionalAvailabilityImpact implements AvailabilityImpact
{
    public function affectedBookings(?int $providerId): array
    {
        return [];
    }

    public function isProvisional(): bool
    {
        return true;
    }
}
