<?php

namespace App\Services\Rtc;

use App\DeliveryMethod;
use App\MeetingChannel;
use App\Models\Booking;
use App\Models\BookingRtcSession;
use App\Models\User;
use App\ResolvedMeetingChannel;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use LogicException;

/**
 * The meeting generations of a booking (ANIS-RTC-005 6.3 and 6.5).
 *
 * - pin(): generation 1, written by the transaction that confirms the booking. BookingService::confirm()
 *   and BookingAdmin::createForBeneficiary() read the channel at step 6a of the lock order (after
 *   closures, before bookings) and pin after the booking is saved, so the RTC row is written after
 *   the booking lock (DATABASE 5.2). No row means "link". A failing insert is not caught: the
 *   whole confirmation rolls back.
 * - invalidate(): the hook beside dropMeetingLink() in cancel, reschedule, reassign and close. In
 *   the booking change's own transaction, after its booking lock: the active generation is claimed
 *   ended (no room yet) or ending (a room may exist), and every grant is revoked. Room deletion
 *   happens after commit, through the enforcer; no network call is made here.
 * - ensure(): a later generation for a booking already pinned to RTC, created idempotently when
 *   first needed (a join or a page showing the meeting state; those callers come with B6/RTC-07).
 */
class RtcProvisioner
{
    /** Why a generation ended (ANIS-RTC-005-DATABASE 3.1, end_reason). */
    public const END_REASONS = ['deadline', 'admin', 'booking_cancelled', 'rescheduled', 'reassigned', 'closed', 'provider_ineligible', 'switched_to_link', 'rtc_disabled'];

    public function __construct(private RtcChannelSetting $setting, private RtcChannel $channel) {}

    /**
     * Step 6a: "link" while RTC_ENABLED is false (the row is neither read nor locked);
     * otherwise the row read under a shared lock; null when the row is unreadable.
     */
    public function channelForConfirmation(): ?MeetingChannel
    {
        return $this->setting->forConfirmation();
    }

    /** The booking's channel, read current when $lock (for callers holding the booking lock). */
    public function channelOf(Booking $booking, bool $lock = false): ResolvedMeetingChannel
    {
        return $this->channel->resolve($booking, $lock);
    }

    /**
     * Pin the booking just confirmed in the current transaction. An unreadable setting
     * confirms on "link" and is reported as critical with the booking id only (C-01-C11).
     */
    public function pin(Booking $booking, ?MeetingChannel $channel): void
    {
        if ($channel === null) {
            Log::critical('rtc_setting_unreadable', ['booking_id' => $booking->id]);

            return;
        }
        if ($channel !== MeetingChannel::Rtc || $booking->delivery_method !== DeliveryMethod::Remote || $booking->status !== 'confirmed') {
            return;
        }

        $this->newGeneration($booking, 1)->saveOrFail();
    }

    /**
     * End the booking's active generation because the booking changed (VER-BE-06). The caller
     * holds the booking FOR UPDATE inside its transaction. Nothing happens for a booking that
     * has no active generation (every link booking, and a generation already ended).
     *
     * @param  'booking_cancelled'|'rescheduled'|'reassigned'|'closed'  $reason
     */
    public function invalidate(Booking $booking, string $reason, ?User $actor = null): void
    {
        if (DB::transactionLevel() < 1) {
            throw new LogicException('A generation is invalidated inside the transaction of the booking change.');
        }
        if (! in_array($reason, self::END_REASONS, true)) {
            throw new LogicException('Unknown end reason.');
        }
        $this->endActive($booking, $reason, $actor, 'booking_changed');
    }

    /**
     * R9 (RTC-FR-11): an administrator ends the booking's meeting. The caller holds the booking FOR
     * UPDATE in its transaction. The meeting is not provisioned again afterwards (RtcJoin). False
     * when the booking has no meeting that can be ended (none yet, or one already ending or ended).
     */
    public function endByAdministrator(Booking $booking, User $actor): bool
    {
        if (DB::transactionLevel() < 1) {
            throw new LogicException('A meeting is ended inside the transaction of the administrator\'s operation.');
        }

        return $this->endActive($booking, 'admin', $actor, 'admin');
    }

    /**
     * R10, the permanent switch to the external link (ANIS-RTC-005 11; N-04). The caller holds the
     * booking FOR UPDATE in its transaction. From this commit the join is refused for good; the link
     * form opens only once the end is verified (the enforcer's close, two absent reads).
     *
     * - claimed: the active generation is now "ending", every grant revoked;
     * - closed: no room can exist (the previous generation's end was verified), so a closing
     *   generation records the switch as ended, with nothing to delete;
     * - switched: an earlier switch, already verified;
     * - ending: an earlier switch still being verified;
     * - already_link: the booking was never on an integrated meeting;
     * - end_unverified: an earlier end of another kind is still unverified; the switch waits for it.
     *
     * @return 'claimed'|'closed'|'switched'|'ending'|'already_link'|'end_unverified'
     */
    public function switchToLink(Booking $booking, User $actor): string
    {
        if (DB::transactionLevel() < 1) {
            throw new LogicException('A switch to the external link is claimed inside the transaction of the administrator\'s operation.');
        }
        $latest = BookingRtcSession::query()->where('booking_id', $booking->id)->orderByDesc('generation')->lockForUpdate()->first();
        if ($latest === null) {
            return 'already_link';
        }
        if ($latest->end_reason === 'switched_to_link') {
            return $latest->status === 'ended' ? 'switched' : 'ending';
        }
        if ($latest->status === 'ending') {
            return 'end_unverified';
        }
        $now = CarbonImmutable::now('UTC');
        if ($latest->status === 'ended') {
            $closing = $this->newGeneration($booking, $latest->generation + 1)->forceFill([
                'status' => 'ended', 'active_booking_id' => null, 'end_reason' => 'switched_to_link', 'end_claimed_at' => $now,
                'end_verified_at' => $now, 'ended_by' => $actor->getKey(), 'capacity_released_at' => $now,
            ]);
            $closing->saveOrFail();
            $this->event($closing, 'end_claimed', $actor, 'switched_to_link', $now);
            $this->event($closing, 'end_verified', $actor, 'switched_to_link', $now);

            return 'closed';
        }
        // Even a meeting whose room was never created is verified by two reads (ANIS-RTC-005 11, step 3).
        $latest->forceFill(['status' => 'ending', 'end_reason' => 'switched_to_link', 'end_claimed_at' => $now, 'ended_by' => $actor->getKey()])->saveOrFail();
        DB::table('rtc_join_grants')->where('booking_rtc_session_id', $latest->id)->whereNull('revoked_at')
            ->update(['revoked_at' => $now, 'revoke_reason' => 'admin', 'live_key' => null]);
        $this->event($latest, 'end_claimed', $actor, 'switched_to_link', $now);

        return 'claimed';
    }

    /** Claim the booking's active generation ended; false when there is none to claim. */
    private function endActive(Booking $booking, string $reason, ?User $actor, string $revokeReason): bool
    {
        $generation = BookingRtcSession::query()->where('active_booking_id', $booking->id)->lockForUpdate()->first();
        if ($generation === null || $generation->status === 'ending') {
            return false;
        }

        $now = CarbonImmutable::now('UTC');
        // A generation without a room has nothing to delete: it ends at once (DATABASE 4).
        $noRoom = $generation->status === 'provisioned' && $generation->room_created_at === null;
        $generation->forceFill([
            'status' => $noRoom ? 'ended' : 'ending',
            'active_booking_id' => $noRoom ? null : $generation->active_booking_id,
            'end_reason' => $reason,
            'end_claimed_at' => $now,
            'end_verified_at' => $noRoom ? $now : null,
            'ended_by' => $actor?->getKey(),
            // Capacity: nothing was extended before a room existed, so nothing stays held (D-09-C07).
            'capacity_released_at' => $noRoom ? $now : null,
        ])->saveOrFail();

        DB::table('rtc_join_grants')->where('booking_rtc_session_id', $generation->id)->whereNull('revoked_at')
            ->update(['revoked_at' => $now, 'revoke_reason' => $revokeReason, 'live_key' => null]);
        $this->event($generation, 'end_claimed', $actor, $reason, $now);
        if ($noRoom) {
            $this->event($generation, 'end_verified', $actor, $reason, $now);
        }

        return true;
    }

    /**
     * The current generation of a booking pinned to RTC, created when missing (VER-BE-07). Null
     * when the booking does not resolve to "rtc", or while an earlier generation is still ending:
     * a new one is created only after that end is verified, so there is never more than one active
     * generation (D-06-C01). Takes the booking FOR UPDATE, then the generations (DATABASE 5.3).
     */
    public function ensure(int $bookingId): ?BookingRtcSession
    {
        return DB::transaction(function () use ($bookingId) {
            $booking = Booking::query()->whereKey($bookingId)->lockForUpdate()->first();
            if ($booking === null || $this->channel->resolve($booking, lock: true) !== ResolvedMeetingChannel::Rtc) {
                return null;
            }
            $latest = BookingRtcSession::query()->where('booking_id', $booking->id)->orderByDesc('generation')->lockForUpdate()->first();
            if ($latest->status !== 'ended') {
                return $latest->status === 'ending' ? null : $latest;
            }

            try {
                return DB::transaction(function () use ($booking, $latest) {
                    return tap($this->newGeneration($booking, $latest->generation + 1))->saveOrFail();
                });
            } catch (UniqueConstraintViolationException) {
                // Already created by a concurrent request: idempotent (DATABASE 5.4).
                return BookingRtcSession::query()->where('active_booking_id', $booking->id)->first();
            }
        });
    }

    private function newGeneration(Booking $booking, int $generation): BookingRtcSession
    {
        return (new BookingRtcSession)->forceFill([
            'booking_id' => $booking->id,
            'generation' => $generation,
            'active_booking_id' => $booking->id,
            // Random values with no personal data (D-08).
            'room_name' => bin2hex(random_bytes(16)),
            'provider_identity' => bin2hex(random_bytes(12)),
            'beneficiary_identity' => bin2hex(random_bytes(12)),
            'mode' => 'video',
            'status' => 'provisioned',
            'scheduled_ends_at' => $booking->ends_at,
            'effective_ends_at' => $booking->ends_at,
            // The column defaults, set here so the returned model is complete: a join that provisions
            // a generation writes its deadline record from this same instance (VER-DB-01).
            'extended_seconds' => 0,
            'deadline_seq' => 0,
        ]);
    }

    /** An allow-listed technical event (D-06-C06): the reason only. */
    private function event(BookingRtcSession $generation, string $event, ?User $actor, string $reason, CarbonImmutable $at): void
    {
        DB::table('rtc_session_events')->insert([
            'booking_rtc_session_id' => $generation->id, 'source' => 'app', 'event' => $event,
            'actor_user_id' => $actor?->getKey(), 'detail' => json_encode(['reason' => $reason]), 'occurred_at' => $at,
        ]);
    }
}
