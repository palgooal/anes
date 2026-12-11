<?php

namespace App\Services\Rtc;

use App\Models\Booking;
use App\Models\BookingRtcSession;
use App\Models\RtcJoinGrant;
use App\Models\ServiceProvider;
use App\Models\User;
use App\ResolvedMeetingChannel;
use App\Services\Concurrency\LockWait;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Facades\DB;
use SensitiveParameter;

/**
 * Join (R3; ANIS-RTC-005 8.1, CONTRACTS 3.2, CT-01). Three steps, no network call under a lock:
 * 1. under the engine's lock order, check the caller, the channel, the time and the generation;
 * 2. with no lock held, make sure the media room exists and holds a confirmed deadline record;
 * 3. under the same locks again, re-check everything, mark the generation live and issue the
 *    grant: a join id, a one-time exchange code and the browser binding, stored as hashes only.
 * The connect token is signed after commit and has no publish or subscribe permission.
 */
class RtcJoin
{
    /** A room left empty is removed by the media server after this; a later join recreates it. */
    public const EMPTY_TIMEOUT_SECONDS = 300;

    public const MAX_PARTICIPANTS = 2;

    /** End reasons after which a join may provision the booking's next generation (VER-BE-07). */
    public const REPROVISIONED_AFTER = ['rescheduled', 'reassigned'];

    public function __construct(
        private RtcAccess $access,
        private RtcChannel $channel,
        private RtcProvisioner $provisioner,
        private RtcProvider $provider,
        private DeadlineRecord $deadline,
        private RtcHosts $hosts,
        private RtcEventLog $events,
        private LockWait $lockWait,
    ) {}

    /**
     * @param  string  $proofHash  SHA-256 (hex) of a random value the page keeps for the exchange (CT-01-C04).
     * @return array{server_time: string, ws_url: string, token: string, join_id: string, exchange: array{url: string, code: string, expires_at: string}, role: string, mode: string, effective_ends_at: string}
     */
    public function join(int $bookingId, User $user, #[SensitiveParameter] string $sessionId, ?string $mode, string $proofHash): array
    {
        if (! config('anis_rtc.enabled') || ! $this->hosts->configured()) {
            throw new RtcRefused('not_found');
        }
        if (preg_match('/^[0-9a-f]{64}$/D', $proofHash) !== 1) {
            throw new RtcRefused('invalid_request');
        }
        $mode = in_array($mode, ['video', 'audio'], true) ? $mode : null;

        $generation = $this->transaction(fn () => $this->admitted($bookingId, $user)[2]);
        $sequence = $this->ensureRoom($generation);

        $joinId = RtcGrantSecrets::random();
        $code = RtcGrantSecrets::random();
        [$role, $generation] = $this->transaction(function () use ($bookingId, $user, $generation, $sequence, $mode, $joinId, $code, $proofHash, $sessionId) {
            [$role, , $current] = $this->admitted($bookingId, $user);
            if ($current->id !== $generation->id) {
                throw new RtcRefused('media_unavailable');
            }
            $now = CarbonImmutable::now('UTC');
            $wasProvisioned = $current->status === 'provisioned';
            $current->forceFill([
                'status' => 'live',
                'room_created_at' => $current->room_created_at ?? $now,
                'deadline_seq' => max($current->deadline_seq, $sequence),
            ]);
            $grants = RtcJoinGrant::query()->where('booking_rtc_session_id', $current->id)->where('role', $role)->whereNull('revoked_at')->lockForUpdate()->get();
            // RTC-DEC-02: the beneficiary chooses audio or video once, at the first join of a generation.
            if ($role === 'beneficiary' && $mode !== null && ! RtcJoinGrant::query()->where('booking_rtc_session_id', $current->id)->where('role', 'beneficiary')->exists()) {
                $current->mode = $mode;
            }
            $current->saveOrFail();
            if ($wasProvisioned) {
                $this->events->record($current->id, 'app', 'room_created', $user->id, null, ['seq' => $current->deadline_seq]);
            }

            // A repeated join replaces this role's grants not yet activated (CONTRACTS 3.2).
            RtcJoinGrant::query()->whereKey($grants->whereNull('activated_at')->modelKeys())->update(['revoked_at' => $now, 'revoke_reason' => 'superseded']);
            $sessionHash = RtcGrantSecrets::sessionHash($sessionId);
            (new RtcJoinGrant)->forceFill([
                'booking_rtc_session_id' => $current->id, 'user_id' => $user->id, 'role' => $role,
                'join_id_hash' => RtcGrantSecrets::hash($joinId),
                'admission_hash' => RtcGrantSecrets::exchangeHash($code, $proofHash, $current->id, $this->identity($current, $role), $sessionHash),
                'browser_session_hash' => $sessionHash,
                'issued_at' => $now, 'connect_by' => $now->addSeconds((int) config('anis_rtc.connect_seconds')),
            ])->saveOrFail();
            $this->events->record($current->id, 'app', 'grant_issued', $user->id, $role);

            return [$role, $current];
        });

        $now = CarbonImmutable::now('UTC');

        return [
            'server_time' => $now->format('Y-m-d\TH:i:s.v\Z'),
            'ws_url' => $this->hosts->signallingUrl(),
            'token' => $this->provider->connectToken($generation->mediaRoom(), $this->identity($generation, $role), (int) config('anis_rtc.connect_seconds'), $joinId),
            'join_id' => $joinId,
            'exchange' => ['url' => $this->hosts->exchangeUrl(), 'code' => $code, 'expires_at' => $now->addSeconds((int) config('anis_rtc.exchange_seconds'))->toIso8601ZuluString()],
            'role' => $role,
            'mode' => $generation->mode,
            'effective_ends_at' => $generation->effective_ends_at->toIso8601ZuluString(),
        ];
    }

    public function identity(BookingRtcSession $generation, string $role): string
    {
        return $role === 'provider' ? $generation->provider_identity : $generation->beneficiary_identity;
    }

    /**
     * The caller's role, the locked booking and its current generation, in the lock order of
     * DATABASE 5.3 (Join): accounts and eligibility shared, booking FOR UPDATE, generation FOR UPDATE.
     *
     * @return array{0: 'beneficiary'|'provider', 1: Booking, 2: BookingRtcSession}
     */
    private function admitted(int $bookingId, User $user): array
    {
        $found = $this->access->lockParticipants($bookingId, $user) ?? throw new RtcRefused('not_found');
        $booking = Booking::query()->whereKey($bookingId)->lockForUpdate()->firstOrFail();
        $role = $this->access->role($booking, $found, $user);
        if ($role === null) {
            $isProvider = $booking->reserved_provider_id !== null && ServiceProvider::query()->whereKey($booking->reserved_provider_id)->value('user_id') === $user->id;

            throw new RtcRefused($isProvider ? 'ineligible' : 'not_found');
        }
        $channel = $this->channel->resolve($booking, lock: true);
        // A locking read: a plain read here returns the transaction's first snapshot, taken before the
        // booking lock was granted, so a switch, cancel or reschedule committed meanwhile would be missed
        // and the saved generation would overwrite its "ending" (found by VER-DB-11 on MariaDB).
        $latest = BookingRtcSession::query()->where('booking_id', $booking->id)->orderByDesc('generation')->lockForUpdate()->first();
        $now = CarbonImmutable::now('UTC');
        // From the commit of the switch's claim, before its end is verified (CONTRACTS 3.6, N-04-C05).
        if ($latest?->end_reason === 'switched_to_link' && $booking->status === 'confirmed') {
            throw new RtcRefused('switched_to_link');
        }
        if ($channel !== ResolvedMeetingChannel::Rtc) {
            throw new RtcRefused(match (true) {
                $channel === ResolvedMeetingChannel::None && $booking->status === 'confirmed' && $latest !== null => 'ended',
                default => 'not_found',
            });
        }
        if ($now < $booking->starts_at) {
            throw new RtcRefused('too_early');
        }
        // A new generation follows only a booking change that moved the meeting (VER-BE-07). A meeting
        // ended at its deadline, by an administrator or by the technical switch is not revived (12).
        $generation = $latest->status !== 'ended' ? $latest
            : (in_array($latest->end_reason, self::REPROVISIONED_AFTER, true) ? $this->provisioner->ensure($booking->id) : null);
        if ($generation === null || $generation->status === 'ending' || $now >= $generation->effective_ends_at) {
            throw new RtcRefused('ended');
        }

        return [$role, $booking, $generation];
    }

    /**
     * The media room with a confirmed deadline record, created when absent. An existing room with
     * a valid record is left as it is: only an extension moves a deadline (7.2). Returns the
     * sequence the media server holds.
     */
    private function ensureRoom(BookingRtcSession $generation): int
    {
        $room = $generation->mediaRoom();
        $list = $this->provider->listRooms([$room]);
        if (! $list->ok) {
            throw new RtcRefused('media_unavailable');
        }
        $present = collect($list->json['rooms'] ?? [])->firstWhere('name', $room);
        $stored = $present !== null ? $this->deadline->verify(is_string($present['metadata'] ?? null) ? $present['metadata'] : null, $room) : null;
        if ($stored !== null) {
            return $stored['seq'];
        }

        $deadline = $generation->effective_ends_at->getTimestamp();
        $record = $this->deadline->encode($room, $generation->generation, $deadline, $generation->deadline_seq + 1, time(), $generation->extended_seconds);
        $written = $present !== null
            ? $this->provider->updateRoomMetadata($room, $record)
            : $this->provider->createRoom($room, self::EMPTY_TIMEOUT_SECONDS, self::MAX_PARTICIPANTS, $record);
        // A concurrent first join may have written the same deadline: that counts as confirmed.
        $held = $written->ok ? $this->deadline->stored($room) : false;
        if (! is_array($held) || $held['deadline'] !== $deadline) {
            throw new RtcRefused('media_unavailable');
        }

        return $held['seq'];
    }

    private function transaction(Closure $operation): mixed
    {
        return $this->lockWait->run(fn () => DB::transaction($operation, 3), (int) config('anis_booking.lock_wait_seconds', 5), 'Meeting');
    }
}
