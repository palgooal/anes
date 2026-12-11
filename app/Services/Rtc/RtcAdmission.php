<?php

namespace App\Services\Rtc;

use App\Models\BookingRtcSession;
use App\Models\RtcJoinGrant;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

/**
 * Pre-admission (R7; ANIS-RTC-005 8.2, CONTRACTS 3.5; PoC Admission, PoC-verified). The reverse
 * proxy asks before it forwards any signalling request to the media server. A token alone is never
 * enough: the request must carry the admission cookie issued by the exchange (CT-01) for an
 * unrevoked grant of a live generation, a token whose identity, room and join id match that grant,
 * and the ANIS origin. Read only: no lock is taken. A refusal is logged with its code only.
 */
class RtcAdmission
{
    public const COOKIE = '__Secure-anis_rtc_adm';

    /** Grants a connect token must never carry (PoC Admission). */
    private const FORBIDDEN_GRANTS = ['roomAdmin', 'roomCreate', 'roomList', 'roomRecord', 'ingressAdmin', 'hidden', 'recorder', 'agent'];

    public function __construct(private RtcProvider $provider, private RtcHosts $hosts, private RtcJoin $join, private RtcEventLog $events) {}

    /** The response header that carries the substitute token to the reverse proxy (R7-A1). */
    public const TOKEN_HEADER = 'X-Anis-Rtc-Token';

    /**
     * The decision on one signalling request (R7-A1): on admission, a connect-only token that the
     * reverse proxy puts in place of the client's token, so the media server never sees a token it
     * did not get from this check (a refreshed token carries the media permissions, RTC07-F1-OBS-01).
     * Same identity, room and join reference as the admitted grant; no media, no data, short life.
     *
     * @return array{refusal: ?string, token: ?string}
     */
    public function decide(Request $request): array
    {
        $admitted = null;
        $refusal = $this->check($request, $admitted);
        if ($refusal !== null || $admitted === null) {
            return ['refusal' => $refusal ?? 'admission_unknown', 'token' => null];
        }
        [$generation, $grant, $joinId] = $admitted;

        return ['refusal' => null, 'token' => $this->provider->connectToken($generation->mediaRoom(), $this->join->identity($generation, $grant->role), (int) config('anis_rtc.connect_seconds'), $joinId)];
    }

    /**
     * null when the connection may proceed, otherwise the refusal code.
     *
     * @param-out array{0: BookingRtcSession, 1: RtcJoinGrant, 2: string}|null $admitted
     */
    private function check(Request $request, ?array &$admitted = null): ?string
    {
        $admitted = null;
        if (! config('anis_rtc.enabled') || ! $this->hosts->configured()) {
            return 'disabled';
        }
        parse_str((string) parse_url((string) $request->header('X-Forwarded-Uri', ''), PHP_URL_QUERY), $query);
        $origin = $request->header('Origin');
        $token = is_string($query['access_token'] ?? null) && $query['access_token'] !== '' ? $query['access_token'] : null;
        if ($token === null && str_starts_with((string) $request->header('Authorization'), 'Bearer ')) {
            $token = substr((string) $request->header('Authorization'), 7);
        }
        $claims = $token !== null ? $this->provider->tokenClaims($token) : null;
        $video = is_array($claims['video'] ?? null) ? $claims['video'] : [];
        $cookie = $request->cookies->get(self::COOKIE);
        $grant = is_string($cookie) && $cookie !== '' ? RtcJoinGrant::query()->where('admission_hash', RtcGrantSecrets::hash($cookie))->first() : null;
        $generation = $grant !== null ? BookingRtcSession::query()->find($grant->booking_rtc_session_id) : null;
        $metadata = json_decode((string) ($claims['metadata'] ?? ''), true);
        $tokenJoin = is_array($metadata) && is_string($metadata['j'] ?? null) ? $metadata['j'] : null;
        $now = CarbonImmutable::now('UTC');

        $code = match (true) {
            $request->header('X-Forwarded-Host') !== $this->hosts->rtc() => 'host_mismatch',
            $origin === null && $request->headers->has('Sec-WebSocket-Key') => 'origin_missing',
            $origin !== null && ! hash_equals($this->hosts->anisOrigin(), $origin) => 'origin_mismatch',
            $token === null => 'token_missing',
            $claims === null => 'token_invalid',
            ($video['roomJoin'] ?? false) !== true || array_intersect_key($video, array_flip(self::FORBIDDEN_GRANTS)) !== [] => 'token_grant_not_allowed',
            ! is_string($cookie) || $cookie === '' => 'admission_cookie_missing',
            $grant === null || $generation === null => 'admission_unknown',
            $grant->revoked_at !== null => 'revoked',
            $grant->activated_at === null && $now > $grant->connect_by => 'connect_window_passed',
            $generation->status !== 'live' || $now >= $generation->effective_ends_at => 'ended',
            ! hash_equals($this->join->identity($generation, $grant->role), (string) ($claims['sub'] ?? '')) => 'identity_mismatch',
            ! hash_equals($generation->mediaRoom(), (string) ($video['room'] ?? '')) => 'room_mismatch',
            $tokenJoin === null || ! hash_equals($grant->join_id_hash, RtcGrantSecrets::hash($tokenJoin)) => 'join_reference_mismatch',
            default => null,
        };
        if ($code !== null) {
            $this->events->record($generation?->id, 'admission', 'admission_refused', null, $grant?->role, ['refusal' => $code]);
        } else {
            $admitted = [$generation, $grant, $tokenJoin];
        }

        return $code;
    }
}
