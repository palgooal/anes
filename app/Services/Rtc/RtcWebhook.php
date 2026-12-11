<?php

namespace App\Services\Rtc;

use App\Models\BookingRtcSession;
use Carbon\CarbonImmutable;

/**
 * Media-server webhooks (ANIS-RTC-005 10.3; CONTRACTS 4). Informational only (RTC-DEC-15): they
 * never change a booking, a session result or a generation's state by themselves, and are never
 * the only end signal.
 *
 * - Verified first: the JWT signature with the key pair, exp/nbf, and the body hash; otherwise
 *   nothing is stored.
 * - Matched to a generation by the full room name: the random room_name and the generation number
 *   ("<room_name>-g<n>"), so an event of an earlier generation never touches a later one.
 * - Stored once: the event id is the unique external_id; a replay is a no-op.
 * - Follow-up is a check of the current state, never the event's word: participant_joined sweeps
 *   that connection; room_finished of a generation that is ending runs the enforcer's verified
 *   close. An event older than its generation has no follow-up, and no follow-up can revive or end
 *   a meeting on its own.
 */
class RtcWebhook
{
    /** Events with a meaning of their own; any other kind (track_*, egress, …) is stored as "webhook_other". */
    public const EVENTS = ['participant_joined', 'participant_left', 'room_started', 'room_finished'];

    public function __construct(private RtcProvider $provider, private RtcEventLog $events) {}

    /**
     * Verify and store one webhook.
     *
     * @return array{outcome: 'invalid'|'malformed'|'duplicate'|'stored', follow_up: ?\Closure}
     */
    public function receive(string $authorization, string $rawBody): array
    {
        if ($this->provider->webhookClaims($authorization, $rawBody) === null) {
            return ['outcome' => 'invalid', 'follow_up' => null];
        }
        $event = json_decode($rawBody, true);
        $id = is_array($event) ? ($event['id'] ?? null) : null;
        $kind = is_array($event) ? ($event['event'] ?? null) : null;
        if (! is_string($id) || preg_match('/^[A-Za-z0-9_-]{1,64}$/D', $id) !== 1 || ! is_string($kind) || $kind === '') {
            return ['outcome' => 'malformed', 'follow_up' => null];
        }

        $generation = $this->generationOf($event['room']['name'] ?? null);
        $participant = is_array($event['participant'] ?? null) ? $event['participant'] : [];
        $role = $generation === null ? null : match ($participant['identity'] ?? null) {
            $generation->provider_identity => 'provider',
            $generation->beneficiary_identity => 'beneficiary',
            default => null,
        };
        $createdAt = is_numeric($event['createdAt'] ?? null) ? (int) $event['createdAt'] : null;
        $detail = $createdAt === null ? [] : ['latency_ms' => max(0, (int) round(CarbonImmutable::now('UTC')->format('U.u') * 1000) - $createdAt * 1000)];
        $type = in_array($kind, self::EVENTS, true) ? $kind : 'webhook_other';
        if (! $this->events->record($generation?->id, 'webhook', $type, role: $role, detail: $detail, externalId: $id)) {
            return ['outcome' => 'duplicate', 'follow_up' => null];
        }

        return ['outcome' => 'stored', 'follow_up' => $this->followUp($type, $generation, $participant, $createdAt)];
    }

    /** The generation of a media room name, or null for any other name. */
    public function generationOf(mixed $room): ?BookingRtcSession
    {
        if (! is_string($room) || preg_match('/^([0-9a-f]{32})-g(\d{1,9})$/D', $room, $parts) !== 1) {
            return null;
        }

        return BookingRtcSession::query()->where('room_name', $parts[1])->where('generation', (int) $parts[2])->first();
    }

    /** @param  array<string, mixed>  $participant */
    private function followUp(string $type, ?BookingRtcSession $generation, array $participant, ?int $createdAt): ?\Closure
    {
        // An event from before its generation existed is stale: stored, with no follow-up.
        if ($generation === null || ($createdAt !== null && $createdAt < $generation->created_at->getTimestamp())) {
            return null;
        }
        $id = $generation->id;
        $sid = is_string($participant['sid'] ?? null) ? $participant['sid'] : null;

        return match (true) {
            $type === 'participant_joined' && $sid !== null => function () use ($id, $sid) {
                $current = BookingRtcSession::query()->find($id);
                if ($current?->status === 'live') {
                    app(RtcEnforcer::class)->sweep($current, $sid);
                }
            },
            $type === 'room_finished' => function () use ($id) {
                $current = BookingRtcSession::query()->find($id);
                if ($current?->status === 'ending') {
                    app(RtcEnforcer::class)->close($current);
                }
            },
            default => null,
        };
    }
}
