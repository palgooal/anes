<?php

namespace Database\Factories;

use App\Models\BookingRtcSession;
use App\Models\RtcSessionEvent;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RtcSessionEvent>
 */
class RtcSessionEventFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'booking_rtc_session_id' => BookingRtcSession::factory(),
            'source' => 'app',
            'event' => 'grant_issued',
            'occurred_at' => now(),
        ];
    }
}
