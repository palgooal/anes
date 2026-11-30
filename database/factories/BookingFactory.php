<?php

namespace Database\Factories;

use App\Models\Booking;
use App\Models\Service;
use App\Models\ServiceProvider;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Booking> */
class BookingFactory extends Factory
{
    public function definition(): array
    {
        return [
            'service_id' => Service::factory()->active(),
            'reserved_provider_id' => ServiceProvider::factory(),
            'phone' => '96655'.fake()->unique()->numerify('#######'),
            'name' => 'مستفيد تجريبي', 'email' => 'beneficiary@example.test',
            'city' => 'مدينة تجريبية', 'hospital' => 'مستشفى تجريبي', 'age' => 40, 'gender' => 'male',
            'delivery_method' => 'remote', 'starts_at' => now()->addDay(), 'ends_at' => now()->addDay()->addMinutes(45),
            'duration_minutes' => 45, 'buffer_minutes' => 10, 'status' => 'held',
            'hold_expires_at' => now()->addMinutes(5), 'journey_token' => hash('sha256', fake()->uuid()),
        ];
    }
}
