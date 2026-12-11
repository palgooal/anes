<?php

namespace App\Services\Rtc;

use App\Models\BookingRtcSession;
use App\Models\RtcJoinGrant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * The ANIS enforcer, layer L2 of deadline enforcement (ANIS-RTC-005 10.1, 10.2; port of the PoC
 * Enforcer). Every step reads the authoritative state from the database, is idempotent and is
 * safe with several enforcers at once: claims and ends are conditional updates under the
 * generation's row lock. It locks RTC rows only, so it never takes an engine lock (DATABASE 5.4),
 * and no media-server call is made inside a transaction.
 *
 * - claim: a live generation whose effective end has passed becomes "ending" (reason "deadline");
 *   with RTC_ENABLED false every live generation does (reason "rtc_disabled", 6.4). All its grants
 *   are revoked in the same transaction, so admission refuses at once (L3).
 * - close: delete the room, then read the room list; "ended" only when the room is verified
 *   absent, never on a sent delete. A meeting switched to the external link needs two absent
 *   reads at least two seconds apart (N-04-C02). Unverified: the generation stays "ending", its
 *   capacity stays held, the attempt is recorded and an alert is raised (RTC-DEC-19).
 * - release: capacity is released at the verified end (DATABASE 6.5), except for a meeting switched
 *   to the external link, which keeps it until its effective end.
 * - reconcile: the deadline record on the media server is brought back to the database's effective
 *   end with a higher sequence; an extension left "pending" by a crash is then settled.
 * - sweep: connections that are not an authorized join are removed.
 *
 * It never changes a booking or a session result (D-06-C09, RTC-DEC-15).
 */
class RtcEnforcer
{
    /** Two absent reads this far apart verify a switch to the external link (N-04-C02). */
    public const SECOND_READ_SECONDS = 2;

    /** An unverified end is recorded and alerted at most this often per generation. */
    public const ALERT_SECONDS = 10;

    /** A "pending" extension older than this is left by a failed request, not one in flight. */
    public const SETTLE_AFTER_SECONDS = 30;

    public function __construct(private RtcProvider $provider, private DeadlineRecord $deadline, private RtcEventLog $events) {}

    /**
     * One pass of every step.
     *
     * @return array{claimed: int, ended: int, unverified: int, released: int, reconciled: int, removed: int}
     */
    public function run(): array
    {
        $claimed = $this->claimDue();
        $ended = 0;
        $unverified = 0;
        foreach (BookingRtcSession::query()->where('status', 'ending')->orderBy('id')->get() as $generation) {
            $this->close($generation) ? $ended++ : $unverified++;
        }
        $released = $this->releasePassedHolds();
        $reconciled = 0;
        $removed = 0;
        foreach (BookingRtcSession::query()->where('status', 'live')->orderBy('id')->get() as $generation) {
            $reconciled += $this->reconcile($generation) ? 1 : 0;
            $removed += $this->sweep($generation);
        }

        return compact('claimed', 'ended', 'unverified', 'released', 'reconciled', 'removed');
    }

    /** Claim every generation that must end now. Returns how many this call claimed. */
    public function claimDue(): int
    {
        $now = CarbonImmutable::now('UTC');
        $disabled = ! config('anis_rtc.enabled');
        $due = BookingRtcSession::query()
            ->where(fn ($query) => $query->where(fn ($ended) => $ended->whereIn('status', ['live', 'provisioned'])->where('effective_ends_at', '<=', $now))
                ->when($disabled, fn ($query) => $query->orWhere('status', 'live')))
            ->orderBy('id')->pluck('id');

        return $due->filter(fn (int $id) => $this->claim($id))->count();
    }

    /**
     * Delete the room and verify it is gone; end the generation only then. True when this call
     * verified the end or found it already ended.
     */
    public function close(BookingRtcSession $generation): bool
    {
        $room = $generation->mediaRoom();
        $delete = $this->provider->deleteRoom($room);
        $list = $this->provider->listRooms([$room]);
        $absent = $list->ok && ! collect($list->json['rooms'] ?? [])->contains(fn ($listed) => ($listed['name'] ?? null) === $room);
        if (! $absent) {
            $this->unverified($generation, $list->ok ? $delete->status : $list->status);

            return false;
        }
        if ($generation->end_reason === 'switched_to_link' && ! $this->absentEarlier($generation)) {
            return false;
        }

        return $this->finish($generation->id);
    }

    /**
     * Remove every connection of the generation's room that is not an authorized join (ANIS-RTC-005
     * 8.3). Only $sid when given (a participant_joined webhook). Returns how many were removed.
     */
    public function sweep(BookingRtcSession $generation, ?string $sid = null): int
    {
        $room = $generation->mediaRoom();
        $list = $this->provider->listParticipants($room);
        if (! $list->ok) {
            return 0;
        }
        $removed = 0;
        foreach ($list->json['participants'] ?? [] as $participant) {
            if (! is_array($participant) || ($sid !== null && ($participant['sid'] ?? null) !== $sid)) {
                continue;
            }
            $verdict = $this->verdict($generation, $participant, CarbonImmutable::now('UTC'));
            if ($verdict === null || $verdict === 'pending' || ! $this->stillHeldBy($room, $participant)) {
                continue;
            }
            if ($this->provider->removeParticipant($room, (string) $participant['identity'])->ok) {
                $removed++;
                $this->events->record($generation->id, 'enforcer', 'participant_removed', role: $this->roleOf($generation, $participant), detail: ['refusal' => $verdict]);
            }
        }

        return $removed;
    }

    /**
     * Why a connection must be removed, 'pending' while it may still activate, or null when it is
     * the activated connection of a live grant.
     *
     * @param  array<string, mixed>  $participant
     */
    public function verdict(BookingRtcSession $generation, array $participant, CarbonImmutable $now): ?string
    {
        $role = $this->roleOf($generation, $participant);
        if ($role === null) {
            return 'unknown_identity';
        }
        $metadata = json_decode((string) ($participant['metadata'] ?? ''), true);
        $joinId = is_array($metadata) && is_string($metadata['j'] ?? null) ? $metadata['j'] : null;
        $grant = $joinId !== null && RtcGrantSecrets::isRandom($joinId) ? RtcJoinGrant::query()->where('join_id_hash', RtcGrantSecrets::hash($joinId))
            ->where('booking_rtc_session_id', $generation->id)->where('role', $role)->first() : null;

        return match (true) {
            $grant === null => 'unknown_join',
            $grant->revoked_at !== null => 'revoked',
            $grant->activated_at !== null => $grant->participant_sid === ($participant['sid'] ?? null) ? null : 'replayed_join',
            default => $now <= $grant->connect_by ? 'pending' : 'not_activated',
        };
    }

    /**
     * Bring the deadline record of a live meeting back to the database's effective end, then settle
     * what waited for it: a "pending" extension left by a failed request is confirmed, and the
     * capacity of a reverted extension is released. True when a record was rewritten.
     */
    public function reconcile(BookingRtcSession $generation): bool
    {
        $now = CarbonImmutable::now('UTC');
        if ($generation->room_created_at === null
            || ($generation->extension_state === 'pending' && $generation->extended_at !== null && $generation->extended_at > $now->subSeconds(self::SETTLE_AFTER_SECONDS))) {
            return false;
        }
        $room = $generation->mediaRoom();
        $list = $this->provider->listRooms([$room]);
        $listed = $list->ok ? collect($list->json['rooms'] ?? [])->first(fn ($candidate) => ($candidate['name'] ?? null) === $room) : null;
        if ($listed === null) {
            // Unknown, or the room is absent (emptied, or deleted at the deadline): nothing to write to.
            return false;
        }
        $stored = $this->deadline->verify(is_string($listed['metadata'] ?? null) ? $listed['metadata'] : null, $room);
        $target = $generation->effective_ends_at->getTimestamp();
        $rewritten = false;
        if ($stored === null || $stored['deadline'] !== $target || $stored['gen'] !== $generation->generation) {
            $sequence = max($generation->deadline_seq, $stored['seq'] ?? 0) + 1;
            $claimed = BookingRtcSession::query()->whereKey($generation->id)->where('status', 'live')->where('deadline_seq', $generation->deadline_seq)
                ->where('effective_ends_at', $generation->effective_ends_at)->update(['deadline_seq' => $sequence, 'updated_at' => $now]);
            if ($claimed !== 1) {
                return false;
            }
            if (! $this->deadline->write($room, $generation->generation, $target, $sequence, $generation->extended_seconds, $now->getTimestamp())) {
                Log::critical('rtc_deadline_record_unconfirmed', ['booking_rtc_session_id' => $generation->id]);

                return false;
            }
            $this->events->record($generation->id, 'enforcer', 'deadline_reconciled', detail: ['seq' => $sequence]);
            $rewritten = true;
        }
        $this->settle($generation->id, $generation->effective_ends_at);

        return $rewritten;
    }

    /** Release the held capacity of ended meetings whose effective end has passed (DATABASE 6.5). */
    public function releasePassedHolds(): int
    {
        $now = CarbonImmutable::now('UTC');

        return BookingRtcSession::query()->where('status', 'ended')->whereNull('capacity_released_at')->where('effective_ends_at', '<=', $now)
            ->update(['capacity_released_at' => $now, 'updated_at' => $now]);
    }

    private function claim(int $id): bool
    {
        return DB::transaction(function () use ($id) {
            $generation = BookingRtcSession::query()->whereKey($id)->lockForUpdate()->first();
            $now = CarbonImmutable::now('UTC');
            $due = $generation !== null && in_array($generation->status, ['live', 'provisioned'], true) && $generation->effective_ends_at <= $now;
            $disabled = $generation !== null && $generation->status === 'live' && ! config('anis_rtc.enabled');
            if (! $due && ! $disabled) {
                return false;
            }
            $reason = $due ? 'deadline' : 'rtc_disabled';
            $generation->forceFill(['status' => 'ending', 'end_reason' => $reason, 'end_claimed_at' => $now])->saveOrFail();
            RtcJoinGrant::query()->where('booking_rtc_session_id', $generation->id)->whereNull('revoked_at')
                ->update(['revoked_at' => $now, 'revoke_reason' => 'session_ended', 'live_key' => null]);
            $this->events->record($generation->id, 'enforcer', 'end_claimed', detail: ['reason' => $reason]);

            return true;
        }, 3);
    }

    private function finish(int $id): bool
    {
        return DB::transaction(function () use ($id) {
            $generation = BookingRtcSession::query()->whereKey($id)->lockForUpdate()->first();
            if ($generation === null || $generation->status !== 'ending') {
                return $generation?->status === 'ended';
            }
            $now = CarbonImmutable::now('UTC');
            // A meeting switched to the external link continues there until its effective end (N-04-C09).
            $release = $generation->end_reason !== 'switched_to_link' || $now >= $generation->effective_ends_at;
            $generation->forceFill([
                'status' => 'ended', 'active_booking_id' => null, 'end_verified_at' => $now, 'capacity_released_at' => $release ? $now : null,
            ])->saveOrFail();
            RtcJoinGrant::query()->where('booking_rtc_session_id', $generation->id)->whereNull('revoked_at')
                ->update(['revoked_at' => $now, 'revoke_reason' => 'session_ended', 'live_key' => null]);
            $detail = ['reason' => $generation->end_reason];
            if ($generation->end_reason === 'deadline') {
                $detail['overrun_s'] = max(0, $now->getTimestamp() - $generation->effective_ends_at->getTimestamp());
            }
            $this->events->record($generation->id, 'enforcer', 'end_verified', detail: $detail);

            return true;
        }, 3);
    }

    /** After a pending extension's record is in step: confirm it; after a reverted one's: release the extra capacity. */
    private function settle(int $id, CarbonImmutable $effectiveEnd): void
    {
        DB::transaction(function () use ($id, $effectiveEnd) {
            $generation = BookingRtcSession::query()->whereKey($id)->lockForUpdate()->first();
            if ($generation === null || $generation->status !== 'live' || ! $generation->effective_ends_at->equalTo($effectiveEnd)) {
                return;
            }
            if ($generation->extension_state === 'pending') {
                $generation->forceFill(['extension_state' => 'confirmed'])->saveOrFail();
                $this->events->record($generation->id, 'enforcer', 'extension_confirmed', detail: ['seq' => $generation->deadline_seq]);
            } elseif ($generation->extension_state === 'reverted' && $generation->capacity_released_at === null) {
                $generation->forceFill(['capacity_released_at' => CarbonImmutable::now('UTC')])->saveOrFail();
            }
        }, 3);
    }

    /** Record an unverified end and raise the alert, at most once per ALERT_SECONDS (RTC-DEC-19). */
    private function unverified(BookingRtcSession $generation, int $statusCode): void
    {
        $now = CarbonImmutable::now('UTC');
        $previous = DB::table('rtc_session_events')->where('booking_rtc_session_id', $generation->id)->where('event', 'end_unverified');
        $last = (clone $previous)->max('occurred_at');
        if ($last !== null && CarbonImmutable::parse($last, 'UTC') > $now->subSeconds(self::ALERT_SECONDS)) {
            return;
        }
        $detail = ['attempt' => $previous->count() + 1, 'status_code' => $statusCode];
        if ($now > $generation->effective_ends_at) {
            $detail['overrun_s'] = $now->getTimestamp() - $generation->effective_ends_at->getTimestamp();
        }
        $this->events->record($generation->id, 'enforcer', 'end_unverified', detail: $detail);
        Log::critical('rtc_termination_unverified', ['booking_rtc_session_id' => $generation->id, 'attempt' => $detail['attempt']]);
    }

    /** Whether an absent read at least SECOND_READ_SECONDS ago exists; records this read otherwise. */
    private function absentEarlier(BookingRtcSession $generation): bool
    {
        $now = CarbonImmutable::now('UTC');
        $first = DB::table('rtc_session_events')->where('booking_rtc_session_id', $generation->id)->where('event', 'room_absent')
            ->where('occurred_at', '>=', $generation->end_claimed_at)->min('occurred_at');
        if ($first === null) {
            $this->events->record($generation->id, 'enforcer', 'room_absent');

            return false;
        }

        return CarbonImmutable::parse($first, 'UTC') <= $now->subSeconds(self::SECOND_READ_SECONDS);
    }

    /** @param  array<string, mixed>  $participant */
    private function stillHeldBy(string $room, array $participant): bool
    {
        $list = $this->provider->listParticipants($room);

        return $list->ok && collect($list->json['participants'] ?? [])->contains(fn ($current) => is_array($current)
            && ($current['identity'] ?? null) === ($participant['identity'] ?? null) && ($current['sid'] ?? null) === ($participant['sid'] ?? null));
    }

    /** @param  array<string, mixed>  $participant */
    private function roleOf(BookingRtcSession $generation, array $participant): ?string
    {
        return match ($participant['identity'] ?? null) {
            $generation->provider_identity => 'provider',
            $generation->beneficiary_identity => 'beneficiary',
            default => null,
        };
    }
}
