<?php

namespace App\Services\Rtc;

use App\Models\Booking;
use App\Models\BookingRtcSession;
use App\Models\RtcJoinGrant;
use App\Models\User;
use App\ResolvedMeetingChannel;
use App\Services\Concurrency\LockWait;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use SensitiveParameter;

/**
 * Activation (R4; ANIS-RTC-005 8.3, CONTRACTS 3.3; PoC JoinGate::activate). Media permissions go
 * to one connection only, after ANIS has checked the grant, the browser session that asked for it,
 * the participant the media server reports under the role's identity, and the time. The claim is
 * a database write first (unique live_key: one live connection per role, D-06-C02); permissions
 * are granted after commit and checked again, and a connection that changed hands meanwhile is
 * removed rather than left with a grant.
 */
class RtcActivation
{
    public function __construct(
        private RtcAccess $access,
        private RtcChannel $channel,
        private RtcJoin $join,
        private RtcProvider $provider,
        private RtcEventLog $events,
        private LockWait $lockWait,
    ) {}

    /**
     * @return array{server_time: string, permissions: array{publish: list<string>, subscribe: bool}, effective_ends_at: string}
     */
    public function activate(#[SensitiveParameter] string $joinId, User $user, #[SensitiveParameter] string $sessionId, mixed $participantSid): array
    {
        if (! config('anis_rtc.enabled')) {
            throw new RtcRefused('not_found');
        }
        if (! is_string($participantSid) || preg_match('/^PA_[A-Za-z0-9]{1,37}$/D', $participantSid) !== 1) {
            throw new RtcRefused('invalid_request');
        }
        $grant = RtcJoinGrant::query()->where('join_id_hash', RtcGrantSecrets::hash($joinId))->first();
        if ($grant === null || $grant->user_id !== $user->id || ! hash_equals($grant->browser_session_hash, RtcGrantSecrets::sessionHash($sessionId)) || $grant->revoked_at !== null) {
            throw new RtcRefused('not_found');
        }
        $generation = BookingRtcSession::query()->findOrFail($grant->booking_rtc_session_id);
        if ($grant->activated_at !== null && $grant->participant_sid === $participantSid) {
            return $this->response($generation);
        }
        if ($grant->activated_at === null && CarbonImmutable::now('UTC') > $grant->connect_by) {
            throw new RtcRefused('expired');
        }

        $room = $generation->mediaRoom();
        $identity = $this->join->identity($generation, $grant->role);
        $this->assertConnected($room, $identity, $participantSid, $joinId);

        $replaced = $this->lockWait->run(fn () => DB::transaction(function () use ($grant, $user, $participantSid) {
            $generation = BookingRtcSession::query()->findOrFail($grant->booking_rtc_session_id);
            $locked = $this->access->lockParticipants($generation->booking_id, $user);
            $booking = Booking::query()->whereKey($generation->booking_id)->sharedLock()->firstOrFail();
            if ($locked === null || $this->access->role($booking, $locked, $user) !== $grant->role) {
                throw new RtcRefused('not_found');
            }
            $resolved = $this->channel->resolve($booking);
            $generation = BookingRtcSession::query()->whereKey($generation->id)->sharedLock()->firstOrFail();
            $current = RtcJoinGrant::query()->whereKey($grant->id)->lockForUpdate()->firstOrFail();
            if ($current->revoked_at !== null || $resolved !== ResolvedMeetingChannel::Rtc) {
                throw new RtcRefused('not_found');
            }
            if ($generation->status !== 'live' || CarbonImmutable::now('UTC') >= $generation->effective_ends_at) {
                throw new RtcRefused('ended');
            }
            $liveKey = $generation->id.':'.$current->role;
            $older = RtcJoinGrant::query()->where('live_key', $liveKey)->whereKeyNot($current->id)->lockForUpdate()->get();
            RtcJoinGrant::query()->whereKey($older->modelKeys())->update(['revoked_at' => CarbonImmutable::now('UTC'), 'revoke_reason' => 'replaced', 'live_key' => null]);
            try {
                $current->forceFill(['activated_at' => CarbonImmutable::now('UTC'), 'participant_sid' => $participantSid, 'live_key' => $liveKey])->saveOrFail();
            } catch (UniqueConstraintViolationException) {
                throw new RtcRefused('not_connected');
            }
            $this->events->record($generation->id, 'app', 'grant_activated', $user->id, $current->role);

            return $older->pluck('participant_sid')->filter()->reject(fn (string $sid) => $sid === $participantSid)->values()->all();
        }, 3), (int) config('anis_booking.lock_wait_seconds', 5), 'Meeting');

        $sources = $generation->fresh()->mode === 'audio' ? ['MICROPHONE'] : ['MICROPHONE', 'CAMERA'];
        $granted = $this->provider->updateParticipant($room, $identity, ['can_subscribe' => true, 'can_publish' => true, 'sources' => $sources]);
        $after = $this->participant($room, $identity);
        $still = RtcJoinGrant::query()->whereKey($grant->id)->whereNull('revoked_at')->where('participant_sid', $participantSid)->exists();
        if (! $granted->ok || ($after['sid'] ?? null) !== $participantSid || ! $still) {
            // The identity changed hands, or the grant was revoked, between the check and the grant.
            $this->provider->removeParticipant($room, $identity);
            RtcJoinGrant::query()->whereKey($grant->id)->whereNull('revoked_at')
                ->update(['revoked_at' => CarbonImmutable::now('UTC'), 'revoke_reason' => 'superseded', 'live_key' => null]);
            $this->events->record($generation->id, 'app', 'grant_revoked', $user->id, $grant->role, ['reason' => 'grant_not_confirmed']);

            throw new RtcRefused('media_unavailable');
        }
        if ($replaced !== [] && ($after['sid'] ?? null) !== null) {
            // The media server already replaced the older connection of the same identity; nothing else to remove.
            $this->events->record($generation->id, 'app', 'grant_revoked', $user->id, $grant->role, ['reason' => 'replaced']);
        }

        return $this->response($generation->fresh());
    }

    private function assertConnected(string $room, string $identity, string $participantSid, string $joinId): void
    {
        $participant = $this->participant($room, $identity, $listed);
        if (! $listed) {
            throw new RtcRefused('media_unavailable');
        }
        if ($participant === null || ($participant['sid'] ?? null) !== $participantSid) {
            throw new RtcRefused('not_connected');
        }
        $metadata = json_decode((string) ($participant['metadata'] ?? ''), true);
        if (! is_array($metadata) || ! is_string($metadata['j'] ?? null) || ! hash_equals($joinId, $metadata['j'])) {
            throw new RtcRefused('identity_mismatch');
        }
    }

    /** @return array<string, mixed>|null */
    private function participant(string $room, string $identity, ?bool &$listed = null): ?array
    {
        $list = $this->provider->listParticipants($room);
        $listed = $list->ok;

        return collect($list->json['participants'] ?? [])->first(fn (array $participant) => ($participant['identity'] ?? null) === $identity);
    }

    private function response(BookingRtcSession $generation): array
    {
        return [
            'server_time' => CarbonImmutable::now('UTC')->format('Y-m-d\TH:i:s.v\Z'),
            'permissions' => ['publish' => $generation->mode === 'audio' ? ['microphone'] : ['camera', 'microphone'], 'subscribe' => true],
            'effective_ends_at' => $generation->effective_ends_at->toIso8601ZuluString(),
        ];
    }
}
