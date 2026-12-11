<?php

namespace App\Services\Rtc;

use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * The append-only technical meeting log (ANIS-RTC-005-DATABASE 3.3). detail keeps allow-listed
 * keys only (D-06-C06), and only values that cannot carry a secret or a person (VER-UN-06): numbers,
 * booleans and short codes. A string with an "@", a token shape or the length of a random secret is
 * dropped, as is anything else; never the event. request_id is the client's random extension id,
 * kept for idempotency (CONTRACTS 3.4).
 */
class RtcEventLog
{
    public const DETAIL_KEYS = ['minutes', 'reason', 'seq', 'attempt', 'latency_ms', 'overrun_s', 'status_code', 'refusal', 'request_id'];

    /** The longest string kept: a UUID fits, a 43-character secret or a token does not. */
    public const MAX_VALUE_LENGTH = 40;

    /** @param  array<string, mixed>  $detail */
    public function record(?int $generationId, string $source, string $event, ?int $actorId = null, ?string $role = null, array $detail = [], ?string $externalId = null): bool
    {
        $detail = array_filter(array_intersect_key($detail, array_flip(self::DETAIL_KEYS)), fn (mixed $value) => self::isSafe($value));

        $row = [
            'booking_rtc_session_id' => $generationId, 'source' => $source, 'event' => $event, 'role' => $role, 'external_id' => $externalId,
            'actor_user_id' => $actorId, 'detail' => $detail === [] ? null : json_encode($detail), 'occurred_at' => CarbonImmutable::now('UTC'),
        ];
        try {
            return DB::table('rtc_session_events')->insert($row);
        } catch (UniqueConstraintViolationException $duplicate) {
            // A webhook replay: the unique external id makes it a no-op (DATABASE 5.4). Only that
            // key can collide; any other error is raised.
            if ($externalId === null) {
                throw $duplicate;
            }

            return false;
        }
    }

    /** A number, a boolean, or a short code: letters, digits, "_", "-", ":" and ".", not a JWT. */
    public static function isSafe(mixed $value): bool
    {
        if (is_int($value) || is_float($value) || is_bool($value)) {
            return true;
        }

        return is_string($value) && preg_match('/^[A-Za-z0-9_:.-]{1,'.self::MAX_VALUE_LENGTH.'}$/D', $value) === 1
            && ! str_starts_with($value, 'eyJ') && substr_count($value, '.') < 2;
    }
}
