<?php

namespace Database\Factories;

use App\Models\BookingRtcSession;
use App\Models\RtcJoinGrant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RtcJoinGrant>
 */
class RtcJoinGrantFactory extends Factory
{
    /**
     * An issued, not yet activated grant. Only random hashes: no real secret is involved.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'booking_rtc_session_id' => BookingRtcSession::factory(),
            'role' => 'beneficiary',
            'join_id_hash' => hash('sha256', random_bytes(32)),
            'admission_hash' => hash('sha256', random_bytes(32)),
            'browser_session_hash' => hash('sha256', random_bytes(32)),
            'issued_at' => now(),
            'connect_by' => now()->addMinute(),
        ];
    }
}
