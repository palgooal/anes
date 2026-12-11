<?php

namespace App\Services\Rtc;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The append-only technical meeting log (ANIS-RTC-005-DATABASE 3.3). detail keeps allow-listed
 * keys only (D-06-C06); anything else is dropped before the insert. request_id is the client's
 * random extension id, kept for idempotency (CONTRACTS 3.4).
 */
class RtcEventLog
{
    public const DETAIL_KEYS = ['minutes', 'reason', 'seq', 'attempt', 'latency_ms', 'overrun_s', 'status_code', 'refusal', 'request_id'];

    /** @param  array<string, mixed>  $detail */
    public function record(?int $generationId, string $source, string $event, ?int $actorId = null, ?string $role = null, array $detail = []): void
    {
        $detail = array_intersect_key($detail, array_flip(self::DETAIL_KEYS));
        DB::table('rtc_session_events')->insert([
            'booking_rtc_session_id' => $generationId, 'source' => $source, 'event' => $event, 'role' => $role,
            'actor_user_id' => $actorId, 'detail' => $detail === [] ? null : json_encode($detail), 'occurred_at' => CarbonImmutable::now('UTC'),
        ]);
    }
}
