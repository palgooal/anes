<?php

namespace Tests\Support;

use App\Models\Booking;
use App\Models\BookingRtcSession;
use App\Models\Service;
use App\Models\ServiceProvider;
use App\Models\User;
use App\Services\Availability\AvailabilityService;
use App\Services\Rtc\RtcProvider;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * A meeting ready to join: Sunday 2026-12-06, 06:00-07:00 UTC (09:00-10:00 Riyadh), confirmed,
 * remote, assigned to an eligible guide, owned by a patient account, pinned to RTC. The provider
 * is available 06:00-13:00 UTC. The media server is the in-memory FakeRtcProvider; keys and host
 * names are random or example values for the test only.
 */
trait RtcMeetingFixture
{
    protected FakeRtcProvider $media;

    protected User $admin;

    protected User $patient;

    protected User $guide;

    protected Service $service;

    protected ServiceProvider $provider;

    protected function setUpMeeting(): void
    {
        $secret = Str::random(48);
        config([
            'anis_rtc.enabled' => true,
            'anis_rtc.hosts' => ['anis' => 'anis.example.test', 'rtc' => 'rtc.example.test', 'turn' => 'turn.example.test'],
            'anis_rtc.livekit.api_key' => 'APItest', 'anis_rtc.livekit.api_secret' => $secret, 'anis_rtc.deadline_key' => Str::random(48),
            'anis_booking.slot_interval' => 15, 'anis_booking.lead_minutes' => 0, 'anis_booking.mode' => 'demo',
        ]);
        $this->media = new FakeRtcProvider('APItest', $secret);
        $this->app->instance(RtcProvider::class, $this->media);

        $this->travelTo(CarbonImmutable::parse('2026-12-01 06:00:00', 'UTC'));
        $this->admin = User::factory()->admin()->create();
        $this->patient = User::factory()->patient()->create();
        $this->service = Service::factory()->active()->create(['duration_minutes' => 60]);
        $this->provider = ServiceProvider::factory()->create();
        $this->guide = $this->provider->user;
        $this->service->providers()->attach($this->provider);
        app(AvailabilityService::class)->createRule($this->admin, $this->provider, [
            'weekday' => 0, 'start_time' => '09:00', 'end_time' => '16:00', 'delivery_method' => 'remote', 'effective_from' => '2026-12-06',
        ]);
    }

    protected function meeting(string $start = '06:00', array $booking = [], array $generation = []): Booking
    {
        $startsAt = CarbonImmutable::parse('2026-12-06 '.$start, 'UTC');
        $meeting = Booking::factory()->create($booking + [
            'service_id' => $this->service->id, 'reserved_provider_id' => $this->provider->id, 'user_id' => $this->patient->id,
            'status' => 'confirmed', 'confirmed_at' => now(), 'reference' => 'ANS-'.strtoupper(Str::random(8)), 'assigned_at' => now(),
            'starts_at' => $startsAt, 'ends_at' => $startsAt->addHour(), 'duration_minutes' => 60, 'buffer_minutes' => 10, 'is_demo' => true,
        ]);
        BookingRtcSession::factory()->create($generation + ['booking_id' => $meeting->id]);

        return $meeting;
    }

    protected function generationOf(Booking $booking): BookingRtcSession
    {
        return BookingRtcSession::query()->where('booking_id', $booking->id)->orderByDesc('generation')->firstOrFail();
    }

    protected function at(string $time): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-06 '.$time, 'UTC'));
    }
}
