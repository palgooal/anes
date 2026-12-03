<?php

namespace Database\Factories;

use App\Models\Booking;
use App\Models\SessionResultReview;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SessionResultReview>
 */
class SessionResultReviewFactory extends Factory
{
    /**
     * Define the model's default state: a review the administrator opened.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'booking_id' => Booking::factory(),
            'kind' => SessionResultReview::KIND_REVIEW,
            'base_version' => 1,
            'opened_by' => User::factory()->admin(),
            'opening_reason' => 'مراجعة إدارية للاختبار',
            'status' => 'open',
        ];
    }
}
