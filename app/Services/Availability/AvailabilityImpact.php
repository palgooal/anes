<?php

namespace App\Services\Availability;

/**
 * The impact check every availability write calls, inside its transaction and
 * after the change is written, before commit (AVL-FR-16). A non-empty answer
 * refuses the change as a whole (P2-D02, BKE-FR-22).
 */
interface AvailabilityImpact
{
    /**
     * References of active bookings the written change takes out of availability.
     *
     * @param  int|null  $providerId  the provider whose availability changed; null for a general closure
     * @return list<string>
     */
    public function affectedBookings(?int $providerId): array;

    /** Whether this is the provisional check of phase 2, which knows no bookings (AVL-FR-17). */
    public function isProvisional(): bool;
}
