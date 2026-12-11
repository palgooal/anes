<?php

namespace App\Services\Rtc;

use App\Models\Booking;
use App\Models\BookingRtcSession;
use App\Models\RtcSessionEvent;
use App\Models\User;
use App\Services\Availability\AvailabilityService;
use App\Services\Availability\BusinessTime;
use App\Services\Booking\BookingService;
use App\Services\Concurrency\LockWait;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * One meeting extension (R5; ANIS-RTC-005 7.2, DATABASE 5.3, CONTRACTS 3.4; PoC SessionExtension,
 * PoC-verified policy RTC-DEC-07): the provider only, in the final five minutes, 5, 10 or 15
 * minutes, once, never in the final two seconds.
 *
 * - T1, under the engine's lock order (accounts, service shared, provider FOR UPDATE, closures
 *   shared, availability, booking FOR UPDATE, other bookings and their generations through
 *   occupancy(), then this generation FOR UPDATE): policy, availability and capacity. The booking's
 *   own times and buffer never change; only the generation's effective end moves (D-06-C04).
 * - With no lock held: the signed deadline record with the next sequence is written and read back.
 * - T2, the generation FOR UPDATE only: confirmed; or reverted to the earlier end. A reverted
 *   extension keeps its capacity until the earlier record is confirmed on the media server.
 * - A repeated request_id returns the first outcome (idempotent).
 */
class RtcExtension
{
    public const WINDOW_SECONDS = 300;

    public const MAX_SECONDS = 900;

    public const CONFIRM_MARGIN_SECONDS = 2;

    /** @var list<int> */
    public const ALLOWED_MINUTES = [5, 10, 15];

    public function __construct(
        private RtcAccess $access,
        private BookingService $engine,
        private AvailabilityService $availability,
        private BusinessTime $time,
        private DeadlineRecord $deadline,
        private RtcEventLog $events,
        private LockWait $lockWait,
    ) {}

    /**
     * @return array{server_time: string, effective_ends_at: string, extended_seconds: int, state: string}
     */
    public function extend(int $bookingId, User $user, mixed $minutes, mixed $requestId): array
    {
        if (! config('anis_rtc.enabled')) {
            throw new RtcRefused('not_found');
        }
        if (! is_string($requestId) || ! Str::isUuid($requestId)) {
            throw new RtcRefused('invalid_request');
        }
        if (! is_int($minutes) || ! in_array($minutes, self::ALLOWED_MINUTES, true)) {
            throw new RtcRefused('invalid_minutes');
        }

        $claimed = $this->transaction(fn () => $this->claim($bookingId, $user, $minutes, strtolower($requestId)));
        if (is_string($claimed)) {
            throw new RtcRefused($claimed);
        }
        if ($claimed instanceof BookingRtcSession) {
            return $this->replay($claimed);
        }
        /** @var array{generation: BookingRtcSession, previous_end: CarbonImmutable} $claimed */
        $generation = $claimed['generation'];
        $previousEnd = $claimed['previous_end'];

        // Counts only when the media server holds the new record before the earlier end passed.
        $written = $this->deadline->write($generation->mediaRoom(), $generation->generation, $generation->effective_ends_at->getTimestamp(),
            $generation->deadline_seq, $generation->extended_seconds) && (float) CarbonImmutable::now('UTC')->format('U.u') < $previousEnd->getTimestamp();

        $settled = $this->transaction(fn () => $this->settle($generation->id, $generation->deadline_seq, $written, $previousEnd, $user));
        if ($settled->extension_state === 'reverted') {
            $this->restoreEarlierRecord($settled);

            throw new RtcRefused('not_confirmed');
        }

        return $this->response($settled);
    }

    /**
     * T1. A refusal code, the generation of an earlier request with the same id, or the claimed extension.
     *
     * @return string|BookingRtcSession|array{generation: BookingRtcSession, previous_end: CarbonImmutable}
     */
    private function claim(int $bookingId, User $user, int $minutes, string $requestId): string|BookingRtcSession|array
    {
        $found = $this->access->lockParticipants($bookingId, $user, forUpdate: true) ?? throw new RtcRefused('not_found');
        $date = $this->time->localDate($found->starts_at);
        $windows = $this->availability->effectiveWindows($found->reserved_provider_id, $date, $date, $found->delivery_method, currentRead: true);
        $booking = Booking::query()->whereKey($bookingId)->lockForUpdate()->firstOrFail();
        $role = $this->access->role($booking, $found, $user);
        if ($role === null) {
            throw new RtcRefused('not_found');
        }
        $newEnd = $booking->ends_at->addMinutes($minutes);
        $available = collect($windows)->contains(fn (array $window) => $booking->starts_at >= $window[0] && $newEnd <= $window[1]);
        // Capacity before this generation's lock, so every booking is locked before any RTC row (DATABASE 5.2).
        $conflict = $role === 'provider' && $available && $this->engine->extensionConflicts($booking, $newEnd);
        $generation = BookingRtcSession::query()->where('active_booking_id', $booking->id)->lockForUpdate()->first();

        $earlier = $generation === null ? null : RtcSessionEvent::query()->where('booking_rtc_session_id', $generation->id)
            ->whereIn('event', ['extension_accepted', 'extension_refused'])->where('detail->request_id', $requestId)->orderBy('id')->first();
        if ($earlier !== null) {
            return $earlier->event === 'extension_accepted' ? $generation : (string) ($earlier->detail['refusal'] ?? 'conflict');
        }

        $now = CarbonImmutable::now('UTC');
        $preciseNow = (float) $now->format('U.u');
        $refusal = match (true) {
            $role !== 'provider' => 'not_provider',
            $generation === null || $generation->status !== 'live' || $now >= $generation->effective_ends_at => 'ended',
            $generation->extension_state !== null || $generation->extended_seconds > 0 => 'already_extended',
            $now < $booking->starts_at || $now < $generation->effective_ends_at->subSeconds(self::WINDOW_SECONDS) => 'window_not_open',
            $preciseNow > $generation->effective_ends_at->getTimestamp() - self::CONFIRM_MARGIN_SECONDS => 'final_seconds',
            ! $available => 'unavailable',
            $conflict => 'conflict',
            default => null,
        };
        if ($refusal !== null) {
            if ($generation !== null) {
                $this->events->record($generation->id, 'app', 'extension_refused', $user->id, $role, ['minutes' => $minutes, 'refusal' => $refusal, 'request_id' => $requestId]);
            }

            return $refusal;
        }

        $previousEnd = $generation->effective_ends_at;
        $claimed = BookingRtcSession::query()->whereKey($generation->id)->where('status', 'live')->whereNull('extension_state')->where('extended_seconds', 0)
            ->update([
                'effective_ends_at' => $newEnd, 'extended_seconds' => $minutes * 60, 'extension_state' => 'pending',
                'extended_at' => $now, 'extended_by' => $user->id, 'deadline_seq' => DB::raw('deadline_seq + 1'), 'updated_at' => $now,
            ]);
        if ($claimed !== 1) {
            return 'already_extended';
        }
        $generation = $generation->fresh();
        $this->events->record($generation->id, 'app', 'extension_accepted', $user->id, 'provider', ['minutes' => $minutes, 'seq' => $generation->deadline_seq, 'request_id' => $requestId]);

        return ['generation' => $generation, 'previous_end' => $previousEnd];
    }

    /** T2: the generation only. */
    private function settle(int $generationId, int $sequence, bool $written, CarbonImmutable $previousEnd, User $user): BookingRtcSession
    {
        $generation = BookingRtcSession::query()->whereKey($generationId)->lockForUpdate()->firstOrFail();
        if ($generation->extension_state !== 'pending' || $generation->deadline_seq !== $sequence) {
            return $generation;
        }
        if ($written) {
            $generation->forceFill(['extension_state' => 'confirmed'])->saveOrFail();
            $this->events->record($generation->id, 'app', 'extension_confirmed', $user->id, 'provider', ['seq' => $sequence]);

            return $generation;
        }
        // The earlier end applies again. extended_seconds stays, so the extended time stays held
        // (occupancy) until the earlier record is confirmed on the media server.
        $generation->forceFill(['extension_state' => 'reverted', 'effective_ends_at' => $previousEnd, 'deadline_seq' => $sequence + 1])->saveOrFail();
        $this->events->record($generation->id, 'app', 'extension_reverted', $user->id, 'provider', ['seq' => $sequence + 1]);

        return $generation;
    }

    /**
     * After a revert: write the earlier end back with the higher sequence. Confirmed, the extra
     * capacity is released. Unconfirmed, what the media server holds is unknown: the capacity stays
     * held, an alert is raised, and the enforcer ends the meeting at the earlier end (B9).
     */
    private function restoreEarlierRecord(BookingRtcSession $generation): void
    {
        $restored = $generation->status === 'live' && $this->deadline->write($generation->mediaRoom(), $generation->generation,
            $generation->effective_ends_at->getTimestamp(), $generation->deadline_seq, 0);
        if ($restored) {
            BookingRtcSession::query()->whereKey($generation->id)->where('extension_state', 'reverted')->whereNull('capacity_released_at')
                ->update(['capacity_released_at' => CarbonImmutable::now('UTC')]);

            return;
        }
        Log::critical('rtc_deadline_record_unconfirmed', ['booking_rtc_session_id' => $generation->id]);
    }

    /** The first outcome of a repeated request (CONTRACTS 3.4). */
    private function replay(BookingRtcSession $generation): array
    {
        if ($generation->extension_state === 'reverted') {
            throw new RtcRefused('not_confirmed');
        }

        return $this->response($generation);
    }

    private function response(BookingRtcSession $generation): array
    {
        return [
            'server_time' => CarbonImmutable::now('UTC')->format('Y-m-d\TH:i:s.v\Z'),
            'effective_ends_at' => $generation->effective_ends_at->toIso8601ZuluString(),
            'extended_seconds' => $generation->extended_seconds,
            'state' => (string) $generation->extension_state,
        ];
    }

    private function transaction(Closure $operation): mixed
    {
        return $this->lockWait->run(fn () => DB::transaction($operation, 3), (int) config('anis_booking.lock_wait_seconds', 5), 'Meeting');
    }
}
