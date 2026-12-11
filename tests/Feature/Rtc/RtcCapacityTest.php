<?php

namespace Tests\Feature\Rtc;

use App\MeetingChannel;
use App\Models\Booking;
use App\Models\BookingRtcSession;
use App\Models\Service;
use App\Models\ServiceProvider;
use App\Models\User;
use App\Services\Availability\AvailabilityImpact;
use App\Services\Availability\AvailabilityService;
use App\Services\Booking\BookingAdmin;
use App\Services\Booking\BookingRefused;
use App\Services\Booking\BookingService;
use App\Services\Rtc\RtcChannelSetting;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use LogicException;
use Tests\Support\RemovesRowsBlockingRollback;
use Tests\TestCase;

/**
 * Capacity held by meetings (ANIS-RTC-005 7.3, DATABASE 6): busy_until, the buffer applied once
 * (VER-BE-22), every booking path (VER-BE-11), release (VER-BE-12) and bookings that are no
 * longer active (F-01, VER-BE-23). The extension itself is written directly here, as its
 * transaction T1 would leave it: the extension service comes with B2 and B6.
 * Sunday 2026-12-06 is a working day, 09:00-16:00 Riyadh (06:00-13:00 UTC); slots every 15
 * minutes; buffer 10 minutes.
 */
class RtcCapacityTest extends TestCase
{
    use DatabaseMigrations;
    use RemovesRowsBlockingRollback;

    private const JOURNEY = 'a-secure-random-session-token-with-32-bytes';

    private User $admin;

    private Service $service;

    private ServiceProvider $provider;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-12-01 06:00:00', 'UTC'));
        Http::preventStrayRequests();
        Notification::fake();
        config([
            'anis_booking.live_approved' => true, 'anis_booking.mode' => 'demo', 'anis_booking.demo_phones' => ['966551234567', '966551234568'],
            'anis_booking.slot_interval' => 15, 'anis_booking.buffer_minutes' => 10, 'anis_booking.lead_minutes' => 0,
        ]);
        $this->admin = User::factory()->admin()->create();
        $this->service = Service::factory()->active()->create(['duration_minutes' => 60]);
        $this->provider = ServiceProvider::factory()->create();
        $this->service->providers()->attach($this->provider);
        app(AvailabilityService::class)->createRule($this->admin, $this->provider, [
            'weekday' => 0, 'start_time' => '09:00', 'end_time' => '16:00', 'delivery_method' => 'remote', 'effective_from' => '2026-12-06',
        ]);
        $this->app->instance(AvailabilityImpact::class, new class implements AvailabilityImpact
        {
            public function isProvisional(): bool
            {
                return false;
            }

            public function affectedBookings(?int $providerId): array
            {
                return [];
            }
        });
    }

    private function at(string $time): CarbonImmutable
    {
        return CarbonImmutable::parse('2026-12-06 '.$time, 'UTC');
    }

    /** A booking at 06:00-07:00 UTC pinned to integrated meetings, entered by the administrator. */
    private function meeting(): Booking
    {
        config(['anis_rtc.enabled' => true]);
        app(RtcChannelSetting::class)->change($this->admin, MeetingChannel::Rtc, MeetingChannel::Link, 'Test change of the default channel');

        return $this->enter('06:00');
    }

    private function enter(string $time): Booking
    {
        return app(BookingAdmin::class)->createForBeneficiary($this->admin, $this->service->id, $this->at($time), [
            'name' => 'اسم تجريبي', 'email' => '', 'phone' => '0551234567', 'city' => 'الرياض', 'hospital' => 'مستشفى تجريبي', 'age' => 50, 'gender' => 'male',
        ], true);
    }

    /** The state an accepted extension leaves on the live generation (ANIS-RTC-005 7.2, T1). */
    private function extend(Booking $booking, int $minutes, array $state = []): BookingRtcSession
    {
        $generation = BookingRtcSession::query()->where('booking_id', $booking->id)->sole();
        $generation->forceFill($state + [
            'status' => 'live', 'room_created_at' => now(), 'effective_ends_at' => $booking->ends_at->addMinutes($minutes),
            'extended_seconds' => $minutes * 60, 'extension_state' => 'confirmed', 'extended_at' => now(), 'deadline_seq' => 1,
        ])->save();

        return $generation;
    }

    /** Run a protected engine method, as the booking paths do. */
    private function engine(Closure $call): mixed
    {
        return Closure::bind($call, app(BookingService::class), BookingService::class)();
    }

    /** Whether the provider is free for a 60-minute slot starting at $start (UTC on 2026-12-06). */
    private function freeAt(CarbonImmutable $start): bool
    {
        $provider = $this->provider->id;

        return $this->engine(function () use ($start, $provider) {
            $slot = ['starts_at' => $start, 'ends_at' => $start->addHour(), 'provider_ids' => [$provider]];

            return $this->freeProviders($slot, $this->occupancy([$provider], $slot['starts_at'], $slot['ends_at']), config('anis_booking.buffer_minutes')) !== [];
        });
    }

    /** @return list<string> local slot starts offered for the day, to the journey given */
    private function listed(?string $journey = null): array
    {
        return array_column(app(BookingService::class)->availableSlots($this->service->id, '2026-12-06', '2026-12-06', journey: $journey), 'local_start');
    }

    private function refusal(Closure $operation): ?string
    {
        try {
            $operation();
        } catch (BookingRefused $refused) {
            return $refused->reason;
        }

        return null;
    }

    // --- VER-BE-22: buffer exactness (N-03) ---------------------------------------------------

    public function test_the_buffer_is_applied_once_after_the_extended_end_to_the_minute(): void
    {
        $meeting = $this->meeting();
        // Without an extension: busy until 07:00, plus the 10-minute buffer.
        $this->assertFalse($this->freeAt($this->at('07:09')));
        $this->assertTrue($this->freeAt($this->at('07:10')));

        $this->extend($meeting, 15);

        $this->assertFalse($this->freeAt($this->at('07:24')), 'effective end + 9 minutes is refused');
        $this->assertTrue($this->freeAt($this->at('07:25')), 'effective end + 10 minutes is allowed: the buffer is not counted twice');
        $busy = $this->engine(fn () => $this->occupancy([$meeting->reserved_provider_id], CarbonImmutable::parse('2026-12-06 07:00', 'UTC'), CarbonImmutable::parse('2026-12-06 08:00', 'UTC')));
        $this->assertSame(['2026-12-06 07:15:00', '2026-12-06 07:00:00', false], [$busy[0]->busyUntil()->toDateTimeString(), $busy[0]->ends_at->toDateTimeString(), $busy[0]->isDirty()]);
        // ends_at is never changed (D-09).
        $this->assertSame('2026-12-06 07:00:00', $meeting->fresh()->ends_at->toDateTimeString());
    }

    public function test_the_occupancy_window_must_cover_the_longest_extension_and_the_buffer(): void
    {
        config(['anis_booking.buffer_minutes' => 50]);

        $this->expectException(LogicException::class);
        $this->freeAt($this->at('07:00'));
    }

    // --- VER-BE-11: every booking path ------------------------------------------------------

    public function test_an_extension_blocks_every_booking_path_that_overlaps_its_end_and_buffer(): void
    {
        $meeting = $this->meeting();
        $other = ServiceProvider::factory()->create();
        $base = ['service_id' => $this->service->id, 'status' => 'confirmed', 'confirmed_at' => now(), 'duration_minutes' => 60, 'buffer_minutes' => 10, 'is_demo' => true, 'assigned_at' => now()];
        $later = Booking::factory()->create($base + ['reference' => 'ANS-CAPLATER', 'reserved_provider_id' => $this->provider->id, 'starts_at' => '2026-12-06 11:00:00', 'ends_at' => '2026-12-06 12:00:00']);
        $elsewhere = Booking::factory()->create($base + ['reference' => 'ANS-CAPOTHER', 'reserved_provider_id' => $other->id, 'starts_at' => '2026-12-06 07:15:00', 'ends_at' => '2026-12-06 08:15:00']);
        $hold = Booking::factory()->create([
            'service_id' => $this->service->id, 'reserved_provider_id' => $this->provider->id, 'phone' => '966551234568', 'journey_token' => hash('sha256', self::JOURNEY),
            'starts_at' => '2026-12-06 07:15:00', 'ends_at' => '2026-12-06 08:15:00', 'duration_minutes' => 60,
            'hold_expires_at' => now()->addMinutes(5), 'phone_verified_at' => now(), 'is_demo' => true,
        ]);
        DB::table('bookings')->where('id', $hold->id)->update(['status' => 'expired']);
        // Before the extension, 07:15 is free (07:00 + 10-minute buffer).
        $this->assertContains('2026-12-06 10:15', $this->listed());

        $this->extend($meeting, 15);
        DB::table('bookings')->where('id', $hold->id)->update(['status' => 'held']);

        // The listing for the journey of the pending hold, which it excludes as its own.
        $this->assertNotContains('2026-12-06 10:15', $this->listed(self::JOURNEY));
        $this->assertContains('2026-12-06 10:30', $this->listed(self::JOURNEY));
        $refusals = [
            'hold' => $this->refusal(fn () => app(BookingService::class)->hold($this->service->id, $this->at('07:15'), [
                'phone' => '966551234567', 'name' => 'Capacity test', 'email' => 'capacity@example.test', 'city' => 'Test city', 'hospital' => 'Test hospital', 'age' => 30, 'gender' => 'male',
            ], str_repeat('b', 40))),
            'confirm' => $this->refusal(fn () => app(BookingService::class)->confirm($hold->id, '966551234568', self::JOURNEY)),
            'admin create' => $this->refusal(fn () => $this->enter('07:15')),
            'reschedule' => $this->refusal(fn () => app(BookingAdmin::class)->reschedule($this->admin, $later->id, $this->at('07:15'))),
            'assign' => $this->refusal(fn () => app(BookingAdmin::class)->assign($this->admin, $elsewhere->id, $this->provider->id)),
        ];

        $this->assertNotContains(null, $refusals, json_encode($refusals));
        $this->assertSame(['confirmed', 'held'], [$later->fresh()->status, $hold->fresh()->status]);
        $this->assertSame(['2026-12-06 11:00:00', $other->id], [$later->fresh()->starts_at->toDateTimeString(), $elsewhere->fresh()->reserved_provider_id]);
    }

    // --- VER-BE-12: release ------------------------------------------------------------------

    public function test_capacity_is_released_only_when_the_release_is_recorded(): void
    {
        $meeting = $this->meeting();
        $generation = $this->extend($meeting, 15);
        $this->assertFalse($this->freeAt($this->at('07:15')));

        // A reverted extension keeps the reservation until its earlier record is confirmed (D-09-C07).
        $generation->forceFill(['extension_state' => 'reverted'])->save();
        $this->assertFalse($this->freeAt($this->at('07:15')));
        // An end claimed but unverified keeps it too (fail-safe).
        $generation->forceFill(['status' => 'ending', 'end_claimed_at' => now(), 'end_reason' => 'deadline'])->save();
        $this->assertFalse($this->freeAt($this->at('07:15')));

        // A verified end records the release, and the time is free again.
        $generation->forceFill(['status' => 'ended', 'end_verified_at' => now(), 'active_booking_id' => null, 'capacity_released_at' => now()])->save();
        $this->assertTrue($this->freeAt($this->at('07:15')));
        $this->assertFalse($this->freeAt($this->at('07:09')), 'the booking itself still occupies its own time');
    }

    // --- VER-BE-23: F-01 ---------------------------------------------------------------------

    public function test_a_booking_closed_or_cancelled_during_an_extended_meeting_still_blocks_until_release(): void
    {
        $meeting = $this->meeting();
        $generation = $this->extend($meeting, 15);
        $this->travelTo(CarbonImmutable::parse('2026-12-06 06:30:00', 'UTC'));

        app(BookingAdmin::class)->close($this->admin, $meeting->id, true);

        $this->assertSame(['completed', 'ending', null], [$meeting->fresh()->status, $generation->fresh()->status, $generation->fresh()->capacity_released_at]);
        $this->assertFalse($this->freeAt($this->at('07:15')));
        $this->assertSame('slot', $this->refusal(fn () => $this->enter('07:15')));
        foreach (['no_show', 'cancelled'] as $status) {
            DB::table('bookings')->where('id', $meeting->id)->update(['status' => $status]);
            $this->assertFalse($this->freeAt($this->at('07:15')), $status);
        }

        $generation->fresh()->forceFill(['status' => 'ended', 'end_verified_at' => now(), 'active_booking_id' => null, 'capacity_released_at' => now()])->save();
        $this->assertTrue($this->freeAt($this->at('07:15')));
        $this->assertTrue($this->freeAt($this->at('07:00')), 'a released booking that is no longer active holds nothing');
    }

    public function test_a_closed_booking_whose_meeting_end_is_unverified_keeps_its_own_time(): void
    {
        $meeting = $this->meeting();
        BookingRtcSession::query()->where('booking_id', $meeting->id)->update(['status' => 'live', 'room_created_at' => now()]);
        $this->travelTo(CarbonImmutable::parse('2026-12-06 06:30:00', 'UTC'));

        app(BookingAdmin::class)->close($this->admin, $meeting->id, false);

        $this->assertFalse($this->freeAt($this->at('07:05')));
        $this->assertTrue($this->freeAt($this->at('07:10')));
        BookingRtcSession::query()->update(['status' => 'ended', 'end_verified_at' => now(), 'capacity_released_at' => now(), 'active_booking_id' => null]);
        $this->assertTrue($this->freeAt($this->at('07:05')));
    }

    public function test_without_rtc_rows_capacity_is_exactly_as_before(): void
    {
        $this->enter('06:00');
        $this->assertSame(0, BookingRtcSession::query()->count());

        $this->assertFalse($this->freeAt($this->at('07:09')));
        $this->assertTrue($this->freeAt($this->at('07:10')));
        $this->assertContains('2026-12-06 10:15', $this->listed());
    }
}
