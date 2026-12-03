<?php

namespace Database\Factories;

use App\Models\Booking;
use App\Models\SessionResult;
use App\Models\User;
use App\SessionOutcome;
use App\UserRole;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SessionResult>
 */
class SessionResultFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'booking_id' => Booking::factory(),
            'version' => 1,
            'outcome' => SessionOutcome::Completed,
            'reason' => null,
            'note' => null,
            'recorded_by' => User::factory()->role(UserRole::Guide),
            'created_at' => now(),
        ];
    }
}
