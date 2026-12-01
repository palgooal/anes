<?php

namespace App\Services\Availability;

/**
 * The impact check every availability write calls inside its transaction, under its
 * locks, before and after the change is written (AVL-FR-16). Bookings only the second
 * answer names refuse the change as a whole (P2-D02, BKE-FR-22).
 */
interface AvailabilityImpact
{
    /**
     * Active bookings outside availability as it stands now in this transaction.
     *
     * @param  int|null  $providerId  the provider whose availability changed; null for a general closure
     * @return array<int, string> booking id => reference
     */
    public function affectedBookings(?int $providerId): array;

    /** Whether this is the provisional check of phase 2, which knows no bookings (AVL-FR-17). */
    public function isProvisional(): bool;
}
