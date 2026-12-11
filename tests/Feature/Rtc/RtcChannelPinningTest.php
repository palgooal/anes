<?php

namespace Tests\Feature\Rtc;

use App\DeliveryMethod;
use App\MeetingChannel;
use App\Models\Booking;
use App\Models\BookingRtcSession;
use App\Models\Service;
use App\Models\ServiceProvider;
use App\Models\User;
use App\ResolvedMeetingChannel;
use App\Services\Availability\AvailabilityImpact;
use App\Services\Availability\AvailabilityService;
use App\Services\Booking\BookingAdmin;
use App\Services\Booking\BookingService;
use App\Services\Rtc\RtcChannel;
use App\Services\Rtc\RtcChannelSetting;
use Carbon\CarbonImmutable;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\Support\RemovesRowsBlockingRollback;
use Tests\TestCase;

/**
 * The channel pin written at confirmation and the channel resolution (VER-UN-01, VER-BE-18 to
 * 21, VER-BE-29). Tuesday 2026-12-01 06:00 UTC; Sunday 2026-12-06 is a working day, 09:00-16:00
 * Riyadh (06:00-13:00 UTC).
 */
class RtcChannelPinningTest extends TestCase
{
    use DatabaseMigrations;
    use RemovesRowsBlockingRollback;

    private const JOURNEY = 'a-secure-random-session-token-with-32-bytes';

    private const PHONES = ['966551234561', '966551234562', '966551234563', '966551234564', '966551234567'];

    private User $admin;

    private Service $service;

    private ServiceProvider $provider;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-12-01 06:00:00', 'UTC'));
        Http::preventStrayRequests();
        Notification::fake();
        config(['anis_booking.live_approved' => true, 'anis_booking.mode' => 'demo', 'anis_booking.demo_phones' => self::PHONES]);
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

    /** A verified website hold, confirmed through BookingService::confirm(). */
    private function confirmAt(string $time, int $phone = 0): Booking
    {
        $hold = Booking::factory()->create([
            'service_id' => $this->service->id, 'reserved_provider_id' => $this->provider->id,
            'phone' => self::PHONES[$phone], 'journey_token' => hash('sha256', self::JOURNEY),
            'starts_at' => '2026-12-06 '.$time.':00', 'ends_at' => CarbonImmutable::parse('2026-12-06 '.$time, 'UTC')->addHour(), 'duration_minutes' => 60,
            'hold_expires_at' => now()->addMinutes(5), 'phone_verified_at' => now(), 'is_demo' => true,
        ]);

        return app(BookingService::class)->confirm($hold->id, self::PHONES[$phone], self::JOURNEY);
    }

    /** A booking the administrator enters, through BookingAdmin::createForBeneficiary(). */
    private function enterAt(string $time): Booking
    {
        return app(BookingAdmin::class)->createForBeneficiary($this->admin, $this->service->id, CarbonImmutable::parse('2026-12-06 '.$time, 'UTC'), [
            'name' => 'اسم تجريبي', 'email' => '', 'phone' => '0551234567', 'city' => 'الرياض', 'hospital' => 'مستشفى تجريبي', 'age' => 50, 'gender' => 'male',
        ], true);
    }

    private function setChannel(MeetingChannel $to): void
    {
        $settings = app(RtcChannelSetting::class);
        $current = MeetingChannel::from(DB::table('rtc_settings')->value('default_channel'));
        $settings->change($this->admin, $to, $current, 'Test change of the default channel');
    }

    private function channel(Booking $booking): ResolvedMeetingChannel
    {
        return app(RtcChannel::class)->resolve($booking->fresh());
    }

    // --- VER-BE-18: pinning on both paths ---------------------------------------------------

    public function test_both_confirmation_paths_pin_generation_one_when_the_effective_default_is_rtc(): void
    {
        config(['anis_rtc.enabled' => true]);
        $this->setChannel(MeetingChannel::Rtc);

        foreach ([$this->confirmAt('06:00'), $this->enterAt('08:00')] as $booking) {
            $pin = BookingRtcSession::query()->where('booking_id', $booking->id)->sole();
            $this->assertSame([1, $booking->id, 'provisioned', 'video', null], [$pin->generation, $pin->active_booking_id, $pin->status, $pin->mode, $pin->room_created_at]);
            $this->assertTrue($pin->scheduled_ends_at->equalTo($booking->ends_at) && $pin->effective_ends_at->equalTo($booking->ends_at));
            $this->assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $pin->room_name);
            $this->assertSame(ResolvedMeetingChannel::Rtc, $this->channel($booking));
        }
    }

    public function test_no_pin_with_the_link_default_or_with_the_switch_off(): void
    {
        config(['anis_rtc.enabled' => true]);
        $onLink = [$this->confirmAt('06:00'), $this->enterAt('08:00')];

        config(['anis_rtc.enabled' => false]);
        DB::table('rtc_settings')->update(['default_channel' => 'rtc']);
        $switchedOff = [$this->confirmAt('09:30', 1)];
        // VER-BE-29: with the switch off the row is not read, so a missing row changes nothing.
        DB::table('rtc_settings')->delete();
        Log::spy();
        $switchedOff[] = $this->confirmAt('11:00', 2);

        foreach ([...$onLink, ...$switchedOff] as $booking) {
            $this->assertSame('confirmed', $booking->status);
            $this->assertSame(ResolvedMeetingChannel::Link, $this->channel($booking));
        }
        $this->assertSame(0, BookingRtcSession::query()->count());
        Log::shouldNotHaveReceived('critical');
    }

    // --- VER-BE-19: toggles ------------------------------------------------------------------

    public function test_each_booking_keeps_the_channel_of_its_confirmation_through_toggles_and_links_are_kept(): void
    {
        config(['anis_rtc.enabled' => true]);
        $bookings = [];
        foreach ([[MeetingChannel::Link, '06:00'], [MeetingChannel::Rtc, '07:30'], [MeetingChannel::Link, '09:00'], [MeetingChannel::Rtc, '10:30']] as $i => [$value, $time]) {
            if ($value->value !== DB::table('rtc_settings')->value('default_channel')) {
                $this->setChannel($value);
            }
            $bookings[] = $this->confirmAt($time, $i);
        }
        app(BookingAdmin::class)->setMeetingLink($this->admin, $bookings[0]->id, 'https://meet.example.test/room-1');

        foreach ([MeetingChannel::Link, MeetingChannel::Rtc, MeetingChannel::Link] as $value) {
            $this->setChannel($value);
            $this->assertSame([ResolvedMeetingChannel::Link, ResolvedMeetingChannel::Rtc, ResolvedMeetingChannel::Link, ResolvedMeetingChannel::Rtc],
                array_map(fn (Booking $booking) => $this->channel($booking), $bookings));
        }
        $this->assertSame([$bookings[0]->id], DB::table('booking_meeting_links')->pluck('booking_id')->all());
        $this->assertSame([$bookings[1]->id, $bookings[3]->id], BookingRtcSession::query()->orderBy('booking_id')->pluck('booking_id')->all());
    }

    // --- VER-BE-20: emergency disable and re-enable ------------------------------------------

    public function test_the_emergency_disable_keeps_pins_and_bookings_confirmed_meanwhile_stay_on_link(): void
    {
        config(['anis_rtc.enabled' => true]);
        $this->setChannel(MeetingChannel::Rtc);
        $pinned = $this->confirmAt('06:00');

        config(['anis_rtc.enabled' => false]);
        $this->assertSame(ResolvedMeetingChannel::RtcUnavailable, $this->channel($pinned));
        $duringOutage = $this->confirmAt('08:00', 1);
        $this->assertSame(ResolvedMeetingChannel::Link, $this->channel($duringOutage));

        config(['anis_rtc.enabled' => true]);
        $this->assertSame(ResolvedMeetingChannel::Rtc, $this->channel($pinned));
        $this->assertSame(ResolvedMeetingChannel::Link, $this->channel($duringOutage));
    }

    // --- VER-BE-21: reschedule and reassign under pins ---------------------------------------

    public function test_rescheduling_and_reassigning_keep_each_pin_whatever_the_current_setting(): void
    {
        $second = ServiceProvider::factory()->create();
        $this->service->providers()->attach($second);
        app(AvailabilityService::class)->createRule($this->admin, $second, [
            'weekday' => 0, 'start_time' => '09:00', 'end_time' => '16:00', 'delivery_method' => 'remote', 'effective_from' => '2026-12-06',
        ]);
        config(['anis_rtc.enabled' => true]);
        $onLink = $this->enterAt('06:00');
        $this->setChannel(MeetingChannel::Rtc);
        $onRtc = $this->enterAt('08:00');
        $pin = BookingRtcSession::query()->sole()->only(['id', 'booking_id', 'generation', 'status']);

        $admin = app(BookingAdmin::class);
        $admin->reschedule($this->admin, $onRtc->id, CarbonImmutable::parse('2026-12-06 10:00', 'UTC'));
        $admin->assign($this->admin, $onRtc->id, $second->id);
        $this->setChannel(MeetingChannel::Link);
        $admin->reschedule($this->admin, $onLink->id, CarbonImmutable::parse('2026-12-06 11:30', 'UTC'));
        $this->setChannel(MeetingChannel::Rtc);
        $admin->assign($this->admin, $onLink->id, $second->id);

        $this->assertSame(ResolvedMeetingChannel::Rtc, $this->channel($onRtc));
        $this->assertSame(ResolvedMeetingChannel::Link, $this->channel($onLink));
        // The pin row stays; the reschedule ended its generation (VER-BE-06), and a later one is created lazily (VER-BE-07).
        $this->assertSame([...$pin, 'status' => 'ended'], BookingRtcSession::query()->sole()->only(['id', 'booking_id', 'generation', 'status']));
        $this->assertSame('rescheduled', BookingRtcSession::query()->sole()->end_reason);
    }

    // --- VER-BE-29: read and failure rules ---------------------------------------------------

    public function test_an_unreadable_setting_confirms_on_link_and_is_reported_with_the_booking_id_only(): void
    {
        config(['anis_rtc.enabled' => true]);
        $this->setChannel(MeetingChannel::Rtc);
        $pinned = $this->confirmAt('06:00');
        Log::spy();

        $confirmed = [];
        foreach ([fn () => DB::table('rtc_settings')->update(['default_channel' => 'zoom']), fn () => DB::table('rtc_settings')->delete()] as $i => $break) {
            $break();
            $confirmed[] = $booking = $this->confirmAt(['08:00', '10:00'][$i], $i + 1);
            $this->assertSame('confirmed', $booking->status);
            $this->assertSame(ResolvedMeetingChannel::Link, $this->channel($booking));
            Log::shouldHaveReceived('critical')->with('rtc_setting_unreadable', ['booking_id' => $booking->id])->once();
        }

        $this->assertSame([$pinned->id], BookingRtcSession::query()->pluck('booking_id')->all());
        $this->assertSame(ResolvedMeetingChannel::Rtc, $this->channel($pinned));
    }

    public function test_a_database_error_while_reading_the_setting_rolls_the_whole_confirmation_back(): void
    {
        config(['anis_rtc.enabled' => true]);
        Schema::drop('rtc_settings');

        try {
            $this->confirmAt('06:00');
            $this->fail('The confirmation must fail.');
        } catch (RuntimeException $failure) {
            $this->assertSame('Booking database operation failed.', $failure->getMessage());
        }

        $this->assertSame(['held'], Booking::query()->pluck('status')->all());
        $this->assertNull(Booking::query()->sole()->reference);
        $this->assertSame(0, BookingRtcSession::query()->count());
        Notification::assertNothingSent();
    }

    public function test_a_failing_pin_insert_rolls_the_whole_confirmation_back_on_both_paths(): void
    {
        config(['anis_rtc.enabled' => true]);
        $this->setChannel(MeetingChannel::Rtc);
        DB::listen(function (QueryExecuted $query) {
            if (str_starts_with(strtolower($query->sql), 'insert') && str_contains($query->sql, 'booking_rtc_sessions')) {
                throw new RuntimeException('Forced pin failure.');
            }
        });

        foreach ([fn () => $this->confirmAt('06:00'), fn () => $this->enterAt('08:00')] as $path) {
            try {
                $path();
                $this->fail('The confirmation must fail.');
            } catch (RuntimeException $failure) {
                $this->assertSame('Forced pin failure.', $failure->getMessage());
            }
        }

        $this->assertSame(['held'], Booking::query()->pluck('status')->all());
        $this->assertSame(0, BookingRtcSession::query()->count());
        $this->assertSame(0, DB::table('booking_events')->count());
        Notification::assertNothingSent();
    }

    // --- VER-UN-01: the resolution table -----------------------------------------------------

    public function test_the_channel_resolution_follows_its_six_rows_in_order(): void
    {
        config(['anis_rtc.enabled' => true]);
        $booking = fn (array $extra = []) => Booking::factory()->create($extra + [
            'service_id' => $this->service->id, 'reserved_provider_id' => $this->provider->id, 'status' => 'confirmed', 'confirmed_at' => now(),
            'starts_at' => '2026-12-06 06:00:00', 'ends_at' => '2026-12-06 07:00:00', 'reference' => 'ANS-'.strtoupper(bin2hex(random_bytes(4))),
        ]);
        $pinned = fn (array $extra = [], array $pin = []) => tap($booking($extra), fn (Booking $b) => BookingRtcSession::factory()->create($pin + ['booking_id' => $b->id]));

        // 1. In person, not confirmed, or past its effective end: none, even when pinned.
        $this->assertSame(ResolvedMeetingChannel::None, $this->channel($pinned(['delivery_method' => DeliveryMethod::InPerson])));
        $this->assertSame(ResolvedMeetingChannel::None, $this->channel($pinned(['status' => 'cancelled'])));
        $this->assertSame(ResolvedMeetingChannel::None, $this->channel($pinned(['starts_at' => '2026-11-30 06:00:00', 'ends_at' => '2026-12-01 06:00:00'])));
        // An accepted extension moves the effective end past ends_at.
        $extended = $pinned(['starts_at' => '2026-12-01 05:00:00', 'ends_at' => '2026-12-01 05:59:00'], ['effective_ends_at' => '2026-12-01 06:10:00', 'extended_seconds' => 900]);
        $this->assertSame(ResolvedMeetingChannel::Rtc, $this->channel($extended));
        // 2. No generation row: link.
        $this->assertSame(ResolvedMeetingChannel::Link, $this->channel($booking()));
        // 3. A meeting link on a pinned booking: link, the link is kept, and an integrity alert.
        $withLink = $pinned();
        DB::table('booking_meeting_links')->insert(['booking_id' => $withLink->id, 'url' => encrypt('https://meet.example.test/x', false), 'set_by' => $this->admin->id, 'created_at' => now(), 'updated_at' => now()]);
        Log::spy();
        $this->assertSame(ResolvedMeetingChannel::Link, $this->channel($withLink));
        Log::shouldHaveReceived('alert')->once();
        $this->assertSame(1, DB::table('booking_meeting_links')->where('booking_id', $withLink->id)->count());
        // 4. Switched to the external link: link, permanently, even after a later generation number.
        $switched = $pinned([], ['status' => 'ended', 'active_booking_id' => null, 'end_reason' => 'switched_to_link', 'end_claimed_at' => now(), 'end_verified_at' => now()]);
        $this->assertSame(ResolvedMeetingChannel::Link, $this->channel($switched));
        // 5. and 6. The switch decides between rtc_unavailable and rtc.
        $rtc = $pinned();
        $this->assertSame(ResolvedMeetingChannel::Rtc, $this->channel($rtc));
        config(['anis_rtc.enabled' => false]);
        $this->assertSame(ResolvedMeetingChannel::RtcUnavailable, $this->channel($rtc));
        $this->assertSame(ResolvedMeetingChannel::Link, $this->channel($switched));
    }
}
