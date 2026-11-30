<?php

namespace Tests\Feature\Booking;

use App\DeliveryMethod;
use App\Models\Booking;
use App\Models\Service;
use App\Models\ServiceProvider;
use App\Models\User;
use App\Services\Availability\AvailabilityRefused;
use App\Services\Availability\AvailabilityService;
use App\Services\Booking\BookingService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AvailableSlotsTest extends TestCase
{
    use LazilyRefreshDatabase;

    #[DataProvider('invalidSettings')]
    public function test_invalid_settings_fail_closed(string $key, mixed $value): void
    {
        config(['anis_booking.'.$key => $value]);
        $this->expectException(AvailabilityRefused::class);
        app(AvailabilityService::class)->candidateSlots(1, '2026-12-06', '2026-12-06');
    }

    public static function invalidSettings(): array
    {
        return [
            ['slot_interval', 0], ['slot_interval', 20], ['slot_interval', '30'],
            ['buffer_minutes', -5], ['buffer_minutes', 65], ['buffer_minutes', 7],
            ['lead_minutes', -1], ['lead_minutes', 1440],
            ['horizon_days', 0], ['horizon_days', 91],
        ];
    }

    public function test_lead_time_horizon_and_range_boundaries(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-06 06:00:00', 'UTC'));
        config(['anis_booking.lead_minutes' => 240, 'anis_booking.horizon_days' => 7]);
        $service = Service::factory()->active()->create(['duration_minutes' => 30]);
        $provider = ServiceProvider::factory()->create();
        $service->providers()->attach($provider);
        $av = app(AvailabilityService::class);
        $av->createRule(User::factory()->admin()->create(), $provider, [
            'weekday' => 0, 'start_time' => '09:00', 'end_time' => '14:00',
            'delivery_method' => 'remote', 'effective_from' => '2026-12-01',
        ]);
        $slots = $av->candidateSlots($service->id, '2026-12-01', '2027-01-01');
        $this->assertSame('2026-12-06 10:00:00', $slots[0]['starts_at']->toDateTimeString());
        $this->assertSame('2026-12-13 10:30:00', end($slots)['starts_at']->toDateTimeString());
        $this->assertSame([], $av->candidateSlots($service->id, '2026-12-14', '2026-12-15'));
        $this->assertSame([], $av->candidateSlots($service->id, '2026-12-01', '2026-12-02'));
        $this->expectException(AvailabilityRefused::class);
        $av->candidateSlots($service->id, '2026-12-07', '2026-12-06');
    }

    public function test_closures_and_eligibility_changes_are_visible_immediately_without_cache(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-01 06:00:00', 'UTC'));
        $service = Service::factory()->active()->create(['duration_minutes' => 30]);
        $provider = ServiceProvider::factory()->create();
        $service->providers()->attach($provider);
        $admin = User::factory()->admin()->create();
        $av = app(AvailabilityService::class);
        $av->createRule($admin, $provider, [
            'weekday' => 0, 'start_time' => '09:00', 'end_time' => '11:00',
            'delivery_method' => 'remote', 'effective_from' => '2026-12-06',
        ]);
        $this->assertCount(4, $av->candidateSlots($service->id, '2026-12-06', '2026-12-06'));
        $block = $av->createBlock($admin, null, [
            'start_date' => '2026-12-06', 'end_date' => '2026-12-06', 'reason' => 'إغلاق تجريبي عام.',
        ]);
        $this->assertSame([], $av->candidateSlots($service->id, '2026-12-06', '2026-12-06'));
        $av->deleteBlock($admin, $block);
        $this->assertCount(4, $av->candidateSlots($service->id, '2026-12-06', '2026-12-06'));
        $service->providers()->detach($provider);
        $this->assertSame([], $av->candidateSlots($service->id, '2026-12-06', '2026-12-06'));
    }

    public function test_theoretical_capacity_counts_distinct_providers_without_applying_buffer(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-01 06:00:00', 'UTC'));
        $service = Service::factory()->active()->create(['duration_minutes' => 60]);
        $av = app(AvailabilityService::class);
        $admin = User::factory()->admin()->create();
        foreach (ServiceProvider::factory()->count(2)->create() as $provider) {
            $service->providers()->attach($provider);
            $av->createRule($admin, $provider, [
                'weekday' => 0, 'start_time' => '09:00', 'end_time' => '10:00',
                'delivery_method' => 'remote', 'effective_from' => '2026-12-06',
            ]);
        }
        $slots = $av->candidateSlots($service->id, '2026-12-06', '2026-12-06');
        $this->assertCount(1, $slots);
        $this->assertCount(2, array_unique($slots[0]['provider_ids']));
    }

    public function test_weekly_calculation_for_twenty_providers_is_deterministic(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-01 06:00:00', 'UTC'));
        $service = Service::factory()->active()->create(['duration_minutes' => 45]);
        $admin = User::factory()->admin()->create();
        $availability = app(AvailabilityService::class);
        foreach (ServiceProvider::factory()->count(20)->create() as $provider) {
            $service->providers()->attach($provider);
            for ($weekday = 0; $weekday < 7; $weekday++) {
                $availability->createRule($admin, $provider, [
                    'weekday' => $weekday, 'start_time' => '09:00', 'end_time' => '17:00',
                    'delivery_method' => 'remote', 'effective_from' => '2026-12-01',
                ]);
            }
        }
        $started = hrtime(true);
        $slots = app(BookingService::class)->availableSlots($service->id, '2026-12-06', '2026-12-12');
        $elapsed = (hrtime(true) - $started) / 1_000_000;
        $this->assertCount(105, $slots);
        $this->assertSame($slots, app(BookingService::class)->availableSlots($service->id, '2026-12-06', '2026-12-12'));
        if (getenv('ANIS_BOOKING_BENCHMARK') === '1') {
            fwrite(STDERR, 'E2 weekly slots (20 providers): '.round($elapsed, 1).' ms'.PHP_EOL);
        }
    }

    public function test_confirmed_occupancy_keeps_its_buffer_snapshot_until_cancelled(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-01 06:00:00', 'UTC'));
        $service = Service::factory()->active()->create(['duration_minutes' => 30]);
        $provider = ServiceProvider::factory()->create();
        $service->providers()->attach($provider);
        app(AvailabilityService::class)->createRule(User::factory()->admin()->create(), $provider, [
            'weekday' => 0, 'start_time' => '09:00', 'end_time' => '11:00',
            'delivery_method' => 'remote', 'effective_from' => '2026-12-06',
        ]);
        $booking = Booking::factory()->create([
            'service_id' => $service->id, 'reserved_provider_id' => $provider->id,
            'starts_at' => '2026-12-06 06:00:00', 'ends_at' => '2026-12-06 06:30:00',
            'duration_minutes' => 30, 'buffer_minutes' => 10, 'status' => 'confirmed',
            'hold_expires_at' => now()->subMinute(),
        ]);
        config(['anis_booking.buffer_minutes' => 0]);
        $engine = app(BookingService::class);
        $this->assertSame(['2026-12-06 10:00', '2026-12-06 10:30'],
            array_column($engine->availableSlots($service->id, '2026-12-06', '2026-12-06'), 'local_start'));
        $booking->forceFill(['status' => 'cancelled'])->save();
        $this->assertCount(4, $engine->availableSlots($service->id, '2026-12-06', '2026-12-06'));
    }

    public function test_slots_use_riyadh_grid_full_coverage_and_unique_providers(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-01 06:00:00', 'UTC'));
        $service = Service::factory()->active()->create(['duration_minutes' => 45]);
        $provider = ServiceProvider::factory()->create();
        $service->providers()->attach($provider);
        $availability = app(AvailabilityService::class);
        $availability->createRule(User::factory()->admin()->create(), $provider, [
            'weekday' => 0, 'start_time' => '09:05', 'end_time' => '11:00',
            'delivery_method' => 'remote', 'effective_from' => '2026-12-06',
        ]);

        $slots = $availability->candidateSlots($service->id, '2026-12-06', '2026-12-06');

        $this->assertSame(['06:30', '07:00'], array_map(fn ($s) => $s['starts_at']->format('H:i'), $slots));
        $this->assertSame([$provider->id], $slots[0]['provider_ids']);
        $this->assertSame('07:15', $slots[0]['ends_at']->format('H:i'));
        $this->assertSame([], $availability->candidateSlots($service->id, '2026-12-06', '2026-12-06', DeliveryMethod::InPerson));
        $provider->user->forceFill(['status' => 'suspended'])->save();
        $this->assertSame([], $availability->candidateSlots($service->id, '2026-12-06', '2026-12-06'));
    }
}
