<?php

namespace Tests\Feature\Rtc;

use App\AuditAction;
use App\MeetingChannel;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\BookingRtcSession;
use App\Models\RtcJoinGrant;
use App\Models\Service;
use App\Models\ServiceProvider;
use App\Models\User;
use App\ResolvedMeetingChannel;
use App\Services\Availability\AvailabilityImpact;
use App\Services\Availability\AvailabilityService;
use App\Services\Booking\BookingAdmin;
use App\Services\Booking\BookingRefused;
use App\Services\Rtc\RtcChannel;
use App\Services\Rtc\RtcChannelSetting;
use App\Services\Rtc\RtcProvisioner;
use Carbon\CarbonImmutable;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Support\RemovesRowsBlockingRollback;
use Tests\TestCase;

/**
 * Booking changes and meeting generations (VER-BE-06, VER-BE-07) and the LNK guard (VER-BE-09).
 * Tuesday 2026-12-01 06:00 UTC; Sunday 2026-12-06 is a working day, 09:00-16:00 Riyadh
 * (06:00-13:00 UTC).
 */
class RtcLifecycleTest extends TestCase
{
    use DatabaseMigrations;
    use RemovesRowsBlockingRollback;

    private User $admin;

    private Service $service;

    private ServiceProvider $provider;

    private ServiceProvider $second;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-12-01 06:00:00', 'UTC'));
        Http::preventStrayRequests();
        Notification::fake();
        config(['anis_booking.live_approved' => true, 'anis_booking.mode' => 'demo', 'anis_booking.demo_phones' => ['966551234567']]);
        $this->admin = User::factory()->admin()->create();
        $this->service = Service::factory()->active()->create(['duration_minutes' => 60]);
        $this->provider = ServiceProvider::factory()->create();
        $this->second = ServiceProvider::factory()->create();
        foreach ([$this->provider, $this->second] as $provider) {
            $this->service->providers()->attach($provider);
            app(AvailabilityService::class)->createRule($this->admin, $provider, [
                'weekday' => 0, 'start_time' => '09:00', 'end_time' => '16:00', 'delivery_method' => 'remote', 'effective_from' => '2026-12-06',
            ]);
        }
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

    private function admin(): BookingAdmin
    {
        return app(BookingAdmin::class);
    }

    private function enterAt(string $time, MeetingChannel $channel = MeetingChannel::Rtc): Booking
    {
        config(['anis_rtc.enabled' => true]);
        $current = MeetingChannel::from(DB::table('rtc_settings')->value('default_channel'));
        if ($current !== $channel) {
            app(RtcChannelSetting::class)->change($this->admin, $channel, $current, 'Test change of the default channel');
        }

        return $this->admin()->createForBeneficiary($this->admin, $this->service->id, CarbonImmutable::parse('2026-12-06 '.$time, 'UTC'), [
            'name' => 'اسم تجريبي', 'email' => '', 'phone' => '0551234567', 'city' => 'الرياض', 'hospital' => 'مستشفى تجريبي', 'age' => 50, 'gender' => 'male',
        ], true);
    }

    /** Generation 1 with a room and two active grants, as after the first join (B6 writes these). */
    private function live(Booking $booking): BookingRtcSession
    {
        $generation = BookingRtcSession::query()->where('booking_id', $booking->id)->sole();
        $generation->forceFill(['status' => 'live', 'room_created_at' => now()])->save();
        RtcJoinGrant::factory()->create(['booking_rtc_session_id' => $generation->id, 'role' => 'beneficiary', 'live_key' => 'live-key-1']);
        RtcJoinGrant::factory()->create(['booking_rtc_session_id' => $generation->id, 'role' => 'provider']);

        return $generation;
    }

    private function channel(Booking $booking): ResolvedMeetingChannel
    {
        return app(RtcChannel::class)->resolve($booking->fresh());
    }

    // --- VER-BE-06: invalidation hooks -------------------------------------------------------

    /** @return array<string, array{string}> */
    public static function changes(): array
    {
        return ['cancel' => ['booking_cancelled'], 'reschedule' => ['rescheduled'], 'reassign' => ['reassigned'], 'close' => ['closed']];
    }

    private function change(string $reason, Booking $booking): Booking
    {
        return match ($reason) {
            'booking_cancelled' => $this->admin()->cancel($this->admin, $booking->id, 'Cancelled for the generation test', true),
            'rescheduled' => $this->admin()->reschedule($this->admin, $booking->id, CarbonImmutable::parse('2026-12-06 10:00', 'UTC'), false, true, 'Rescheduled for the generation test'),
            'reassigned' => $this->admin()->assign($this->admin, $booking->id, $booking->reserved_provider_id === $this->provider->id ? $this->second->id : $this->provider->id),
            'closed' => (function () use ($booking) {
                $this->travelTo(CarbonImmutable::parse('2026-12-06 06:30:00', 'UTC'));

                return $this->admin()->close($this->admin, $booking->id, true);
            })(),
        };
    }

    #[DataProvider('changes')]
    public function test_a_change_ends_a_generation_without_a_room_at_once(string $reason): void
    {
        $booking = $this->enterAt('06:00');
        if ($reason === 'reassigned') {
            $this->admin()->assign($this->admin, $booking->id, $this->provider->id);
        }

        $this->change($reason, $booking);

        $generation = BookingRtcSession::query()->sole();
        $this->assertSame(['ended', null, $reason, $this->admin->id], [$generation->status, $generation->active_booking_id, $generation->end_reason, $generation->ended_by]);
        $this->assertNotNull($generation->end_verified_at);
        $this->assertTrue($generation->end_claimed_at->equalTo($generation->end_verified_at) && $generation->capacity_released_at->equalTo($generation->end_claimed_at));
        $this->assertSame(['end_claimed', 'end_verified'], DB::table('rtc_session_events')->orderBy('id')->pluck('event')->all());
        $this->assertSame(['reason' => $reason], json_decode(DB::table('rtc_session_events')->value('detail'), true));
    }

    #[DataProvider('changes')]
    public function test_a_change_claims_the_end_of_a_live_generation_and_revokes_every_grant_in_the_same_transaction(string $reason): void
    {
        $booking = $this->enterAt('06:00');
        if ($reason === 'reassigned') {
            $this->admin()->assign($this->admin, $booking->id, $this->provider->id);
        }
        $this->live($booking);

        $this->change($reason, $booking);

        $generation = BookingRtcSession::query()->sole();
        // The room may exist: the enforcer deletes it after commit and verifies the end (B9).
        $this->assertSame(['ending', $booking->id, $reason, null, null], [$generation->status, $generation->active_booking_id, $generation->end_reason, $generation->end_verified_at, $generation->capacity_released_at]);
        $this->assertNotNull($generation->end_claimed_at);
        $this->assertSame(0, RtcJoinGrant::query()->whereNull('revoked_at')->count());
        $this->assertSame([['booking_changed', null], ['booking_changed', null]], RtcJoinGrant::query()->get()->map(fn ($grant) => [$grant->revoke_reason, $grant->live_key])->all());
        $this->assertSame(['end_claimed'], DB::table('rtc_session_events')->pluck('event')->all());
    }

    public function test_a_failure_after_the_hook_rolls_back_the_booking_change_the_link_removal_and_the_generation(): void
    {
        $booking = $this->enterAt('06:00');
        $this->live($booking);
        DB::listen(function (QueryExecuted $query) {
            if (str_starts_with(strtolower($query->sql), 'insert') && str_contains($query->sql, 'rtc_session_events')) {
                throw new RuntimeException('Forced event failure.');
            }
        });

        try {
            $this->admin()->cancel($this->admin, $booking->id, 'Cancelled for the rollback test', true);
            $this->fail('The cancellation must fail.');
        } catch (RuntimeException $failure) {
            $this->assertSame('Forced event failure.', $failure->getMessage());
        }

        $this->assertSame('confirmed', $booking->fresh()->status);
        $this->assertSame('live', BookingRtcSession::query()->sole()->status);
        $this->assertSame(2, RtcJoinGrant::query()->whereNull('revoked_at')->count());
        $this->assertSame(0, AuditLog::query()->where('action', AuditAction::BookingCancelled)->count());
    }

    public function test_link_bookings_and_ended_generations_are_left_alone(): void
    {
        $onLink = $this->enterAt('06:00', MeetingChannel::Link);
        $pinned = $this->enterAt('08:00');
        $this->live($pinned);
        $this->admin()->cancel($this->admin, $onLink->id, 'Cancelled for the generation test', true);
        $this->admin()->reschedule($this->admin, $pinned->id, CarbonImmutable::parse('2026-12-06 10:00', 'UTC'), false, true, 'Rescheduled for the generation test');
        $claimed = BookingRtcSession::query()->sole()->only(['status', 'end_reason', 'end_claimed_at']);

        // A second change while the end is unverified keeps the first claim.
        $this->admin()->cancel($this->admin, $pinned->id, 'Cancelled for the generation test', true);

        $this->assertSame(['ending', 'rescheduled'], [$claimed['status'], $claimed['end_reason']]);
        $this->assertEquals($claimed, BookingRtcSession::query()->sole()->only(['status', 'end_reason', 'end_claimed_at']));
        $this->assertSame(1, DB::table('rtc_session_events')->count());
    }

    public function test_the_hook_refuses_to_run_outside_a_transaction(): void
    {
        $booking = $this->enterAt('06:00');

        $this->expectException(LogicException::class);
        app(RtcProvisioner::class)->invalidate($booking, 'booking_cancelled');
    }

    // --- VER-BE-07: re-provisioning ----------------------------------------------------------

    public function test_a_new_generation_is_created_lazily_and_idempotently_after_a_reschedule_or_reassignment(): void
    {
        $booking = $this->enterAt('06:00');
        $provisioner = app(RtcProvisioner::class);
        $this->assertSame(1, $provisioner->ensure($booking->id)->generation);

        $this->admin()->reschedule($this->admin, $booking->id, CarbonImmutable::parse('2026-12-06 10:00', 'UTC'), false, true, 'Rescheduled for the generation test');
        $this->assertSame(1, BookingRtcSession::query()->count());
        $this->assertSame(ResolvedMeetingChannel::Rtc, $this->channel($booking));

        $second = $provisioner->ensure($booking->id);
        $this->assertSame([2, $booking->id, 'provisioned'], [$second->generation, $second->active_booking_id, $second->status]);
        $this->assertTrue($second->effective_ends_at->equalTo($booking->fresh()->ends_at) && $second->scheduled_ends_at->equalTo($booking->fresh()->ends_at));
        $this->assertSame($second->id, $provisioner->ensure($booking->id)->id);
        $this->assertNotSame(BookingRtcSession::query()->where('generation', 1)->value('room_name'), $second->room_name);

        // A first assignment after the reschedule keeps the generation; only a reassignment ends it.
        $this->admin()->assign($this->admin, $booking->id, $this->provider->id);
        $this->assertSame('provisioned', $second->fresh()->status);
        $this->admin()->assign($this->admin, $booking->id, $this->second->id);
        $this->assertSame(['ended', 'reassigned'], [$second->fresh()->status, $second->fresh()->end_reason]);
        $this->assertSame(3, $provisioner->ensure($booking->id)->generation);
    }

    public function test_no_new_generation_while_the_end_is_unverified_nor_for_link_or_cancelled_bookings(): void
    {
        $provisioner = app(RtcProvisioner::class);
        $pinned = $this->enterAt('06:00');
        $this->live($pinned);
        $this->admin()->reschedule($this->admin, $pinned->id, CarbonImmutable::parse('2026-12-06 10:00', 'UTC'), false, true, 'Rescheduled for the generation test');
        $onLink = $this->enterAt('08:00', MeetingChannel::Link);
        $cancelled = $this->enterAt('11:00');
        $this->admin()->cancel($this->admin, $cancelled->id, 'Cancelled for the generation test', true);

        $this->assertNull($provisioner->ensure($pinned->id));
        $this->assertNull($provisioner->ensure($onLink->id));
        $this->assertNull($provisioner->ensure($cancelled->id));
        config(['anis_rtc.enabled' => false]);
        BookingRtcSession::query()->where('booking_id', $pinned->id)->update(['status' => 'ended', 'active_booking_id' => null, 'end_verified_at' => now()]);
        $this->assertNull($provisioner->ensure($pinned->id));
        $this->assertSame(2, BookingRtcSession::query()->count());
    }

    // --- VER-BE-09: LNK guard ----------------------------------------------------------------

    public function test_a_meeting_link_is_refused_while_the_channel_is_rtc_or_rtc_unavailable(): void
    {
        $pinned = $this->enterAt('06:00');
        $onLink = $this->enterAt('08:00', MeetingChannel::Link);

        foreach ([true, false] as $enabled) {
            config(['anis_rtc.enabled' => $enabled]);
            $this->assertSame($enabled ? ResolvedMeetingChannel::Rtc : ResolvedMeetingChannel::RtcUnavailable, $this->channel($pinned));
            try {
                $this->admin()->setMeetingLink($this->admin, $pinned->id, 'https://meet.example.test/room-1');
                $this->fail('The link must be refused.');
            } catch (BookingRefused $refused) {
                $this->assertSame('rtc_channel', $refused->reason);
            }
        }

        $this->admin()->setMeetingLink($this->admin, $onLink->id, 'https://meet.example.test/room-2');
        $this->assertSame([$onLink->id], DB::table('booking_meeting_links')->pluck('booking_id')->all());
        $this->assertSame(1, AuditLog::query()->where('action', AuditAction::BookingMeetingLinkSet)->count());
    }

    public function test_the_staff_link_form_reports_the_refusal_without_storing_anything(): void
    {
        $pinned = $this->enterAt('06:00');

        $this->actingAs($this->admin)->from(route('staff.bookings.show', $pinned))
            ->post(route('staff.bookings.meeting-link', $pinned), ['url' => 'https://meet.example.test/room-1'])
            ->assertRedirect(route('staff.bookings.show', $pinned))->assertSessionHasErrors();

        $this->assertSame(0, DB::table('booking_meeting_links')->count());
        $this->assertSame(0, AuditLog::query()->where('action', AuditAction::BookingMeetingLinkSet)->count());
    }
}
