<?php

namespace Database\Factories;

use App\Models\Booking;
use App\Models\BookingRtcSession;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BookingRtcSession>
 */
class BookingRtcSessionFactory extends Factory
{
    /**
     * Generation 1 of a booking, provisioned and without a room: the pin the confirmation writes.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'booking_id' => Booking::factory(),
            'generation' => 1,
            'active_booking_id' => fn (array $attributes) => $attributes['booking_id'],
            'room_name' => bin2hex(random_bytes(16)),
            'provider_identity' => bin2hex(random_bytes(12)),
            'beneficiary_identity' => bin2hex(random_bytes(12)),
            'mode' => 'video',
            'status' => 'provisioned',
            'scheduled_ends_at' => fn (array $attributes) => Booking::query()->find($attributes['booking_id'])?->ends_at ?? now()->addDay(),
            'effective_ends_at' => fn (array $attributes) => $attributes['scheduled_ends_at'],
        ];
    }

    /** A generation whose end was claimed and verified. */
    public function ended(string $reason = 'deadline'): static
    {
        return $this->state(fn () => [
            'status' => 'ended', 'active_booking_id' => null, 'end_reason' => $reason,
            'end_claimed_at' => now(), 'end_verified_at' => now(), 'capacity_released_at' => now(),
        ]);
    }

    /** A generation whose end was claimed but not verified. */
    public function ending(string $reason = 'deadline'): static
    {
        return $this->state(fn () => ['status' => 'ending', 'end_reason' => $reason, 'end_claimed_at' => now()]);
    }
}
