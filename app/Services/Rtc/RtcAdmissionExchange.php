<?php

namespace App\Services\Rtc;

use App\Models\Booking;
use App\Models\BookingRtcSession;
use App\Models\RtcJoinGrant;
use App\Models\User;
use App\ResolvedMeetingChannel;
use App\Services\Concurrency\LockWait;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use SensitiveParameter;

/**
 * The admission cookie handshake (CT-01, option B). The join response (R3) gives the page a
 * one-time exchange code; the page posts it, with the join id and the random value whose hash
 * it sent with the join, to the signalling host. That host answers with a host-only cookie.
 *
 * - The code is 256 random bits, valid for at most 30 seconds, used once (C-01, C-02).
 * - Consumption is one conditional UPDATE from the stored exchange hash to the cookie hash, under
 *   the grant's row lock: of two requests with the same code at most one changes the row (C-03).
 * - The stored hash covers the code, the browser's proof, the generation, the identity and the
 *   browser session hash written at the join (C-04). The signalling host never receives the ANIS
 *   session cookie, so the session itself is proven at the join (an authenticated, same-origin
 *   request), carried by the hash, and proven again by the session cookie at activation (R4).
 * - Eligibility, channel, generation and time are checked again under the join's lock order (C-05).
 * - Only hashes are stored (C-06); a revoked grant cannot be exchanged (C-10).
 */
class RtcAdmissionExchange
{
    public function __construct(
        private RtcAccess $access,
        private RtcChannel $channel,
        private RtcJoin $join,
        private RtcEventLog $events,
        private LockWait $lockWait,
    ) {}

    /**
     * The admission cookie value and its lifetime in seconds.
     *
     * @return array{cookie: string, max_age: int}
     */
    public function exchange(#[SensitiveParameter] mixed $joinId, #[SensitiveParameter] mixed $code, #[SensitiveParameter] mixed $proof): array
    {
        if (! config('anis_rtc.enabled')) {
            throw new RtcRefused('not_found');
        }
        if (! RtcGrantSecrets::isRandom($joinId) || ! RtcGrantSecrets::isRandom($code) || ! is_string($proof) || preg_match('/^[0-9a-f]{64}$/D', $proof) !== 1) {
            throw new RtcRefused('invalid_request');
        }
        $found = RtcJoinGrant::query()->where('join_id_hash', RtcGrantSecrets::hash($joinId))->first();
        $generationId = $found?->booking_rtc_session_id;
        $bookingId = $generationId !== null ? BookingRtcSession::query()->whereKey($generationId)->value('booking_id') : null;
        $user = $found?->user_id !== null ? User::query()->find($found->user_id) : null;
        if ($found === null || $bookingId === null || $user === null) {
            throw new RtcRefused('not_found');
        }

        $cookie = RtcGrantSecrets::random();
        $outcome = $this->lockWait->run(fn () => DB::transaction(function () use ($found, $bookingId, $user, $code, $proof, $cookie) {
            $locked = $this->access->lockParticipants($bookingId, $user);
            $booking = Booking::query()->whereKey($bookingId)->lockForUpdate()->firstOrFail();
            $role = $locked !== null ? $this->access->role($booking, $locked, $user) : null;
            $generation = BookingRtcSession::query()->whereKey($found->booking_rtc_session_id)->lockForUpdate()->firstOrFail();
            $grant = RtcJoinGrant::query()->whereKey($found->id)->lockForUpdate()->firstOrFail();
            $now = CarbonImmutable::now('UTC');
            $expected = RtcGrantSecrets::exchangeHash($code, (string) hash('sha256', $proof), $generation->id, $this->join->identity($generation, $grant->role), $grant->browser_session_hash);

            $refusal = match (true) {
                $grant->revoked_at !== null => 'revoked',
                ! hash_equals($grant->admission_hash, $expected) => 'exchange_mismatch',
                $now->greaterThan($grant->issued_at->addSeconds((int) config('anis_rtc.exchange_seconds'))) => 'expired',
                $role !== $grant->role => 'ineligible',
                $this->channel->resolve($booking, lock: true) !== ResolvedMeetingChannel::Rtc => 'channel',
                $generation->status !== 'live' || $generation->active_booking_id !== $booking->id || $now >= $generation->effective_ends_at => 'ended',
                default => null,
            };
            if ($refusal === null) {
                $consumed = RtcJoinGrant::query()->whereKey($grant->id)->whereNull('revoked_at')->where('admission_hash', $expected)
                    ->update(['admission_hash' => RtcGrantSecrets::hash($cookie)]);
                $refusal = $consumed === 1 ? null : 'exchange_mismatch';
            }
            $this->events->record($generation->id, 'admission', $refusal === null ? 'admission_issued' : 'admission_refused', null, $grant->role, $refusal === null ? [] : ['refusal' => $refusal]);

            return $refusal === null ? $generation->effective_ends_at : $refusal;
        }, 3), (int) config('anis_booking.lock_wait_seconds', 5), 'Meeting');

        if (is_string($outcome)) {
            throw new RtcRefused($outcome === 'expired' ? 'expired' : 'not_found');
        }

        // The cookie outlives an extension; ANIS decides on every admission (8.2) anyway.
        $maxAge = max(1, $outcome->getTimestamp() - CarbonImmutable::now('UTC')->getTimestamp() + RtcExtension::MAX_SECONDS);

        return ['cookie' => $cookie, 'max_age' => $maxAge];
    }
}
