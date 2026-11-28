<?php

namespace Database\Factories;

use App\Models\Service;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * An inactive, remote-only test service placed after the existing ones.
 * Tests only: launch services are entered from the admin panel (ANIS-DEV-DEC-005).
 *
 * @extends Factory<Service>
 */
class ServiceFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => 'خدمة اختبار '.fake()->unique()->numberBetween(1, 999999),
            'description' => 'وصف خدمة اختبار لا يمثل خدمة حقيقية.',
            'duration_minutes' => 45,
            'supports_remote' => true,
            'supports_in_person' => false,
            'is_active' => false,
            'sort_order' => fn () => (int) Service::query()->max('sort_order') + 1,
        ];
    }

    public function active(): static
    {
        return $this->state(fn (array $attributes) => ['is_active' => true]);
    }
}
