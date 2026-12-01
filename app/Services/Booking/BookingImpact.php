<?php

namespace App\Services\Booking;

use App\Models\Booking;
use App\Services\Availability\AvailabilityImpact;
use App\Services\Availability\AvailabilityService;
use Carbon\CarbonImmutable;

/**
 * The real impact check (BKE-FR-21): every active booking has one reserved provider,
 * assigned or not, so the change affects it when that provider's effective
 * availability no longer contains it.
 *
 * Runs inside the availability write, whose locks (the provider and "closures") exclude
 * every operation that places a booking there. They are taken before its first plain
 * read, so plain reads see everything committed before them. Locking reads here would
 * only make the writes of two providers deadlock on each other's gaps.
 *
 * Real bookings are always protected. Demo bookings never restrict real operation:
 * they count in demo mode only (BKE-FR-28).
 */
class BookingImpact implements AvailabilityImpact
{
    public function affectedBookings(?int $providerId): array
    {
        // Resolved here: AvailabilityService itself depends on this check.
        $availability = app(AvailabilityService::class);
        $now = CarbonImmutable::now('UTC');
        $windows = [];
        $affected = [];

        $bookings = Booking::query()->active($now)->where('ends_at', '>', $now)
            ->when($providerId !== null, fn ($q) => $q->where('reserved_provider_id', $providerId))
            ->when(config('anis_booking.mode') !== 'demo', fn ($q) => $q->where('is_demo', false))
            ->orderBy('starts_at')->get();

        foreach ($bookings as $booking) {
            $date = $booking->localDate();
            $key = "{$booking->reserved_provider_id}|{$date}|{$booking->delivery_method->value}";
            $windows[$key] ??= $availability->effectiveWindows($booking->reserved_provider_id, $date, $date, $booking->delivery_method);

            foreach ($windows[$key] as [$start, $end]) {
                if ($booking->starts_at >= $start && $booking->ends_at <= $end) {
                    continue 2;
                }
            }
            $affected[$booking->id] = ($booking->reference ?? "حجز مؤقت {$date} {$booking->localTime()}").($booking->is_demo ? ' (تجريبي)' : '');
        }

        return $affected;
    }

    public function isProvisional(): bool
    {
        return false;
    }
}
