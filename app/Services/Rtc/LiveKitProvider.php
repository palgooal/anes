<?php

namespace App\Services\Rtc;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use LogicException;
use SensitiveParameter;
use Throwable;

/**
 * LiveKit server API over Twirp with Laravel's HTTP client, and HS256 tokens signed with
 * hash_hmac: no SDK and no new dependency (D-05). Ported from the RTC-04 PoC (`App\Poc\LiveKit`,
 * PoC-verified) with these changes for production:
 * - keys come from config/anis_rtc.php only; a missing key or a secret shorter than 32 bytes
 *   refuses to sign, and an API call is refused without a request;
 * - every participant token is connect-only (8.1): the PoC's ungated mode is gone;
 * - webhook verification also checks the algorithm and nbf, with the 10-second tolerance of
 *   CONTRACTS 4;
 * - no call is made inside a database transaction, so no network wait holds a lock (6.5).
 * Tokens, secrets and request bodies are never logged or returned in an error.
 */
class LiveKitProvider implements RtcProvider
{
    /** Clock tolerance for webhook tokens, in seconds (CONTRACTS 4). */
    public const WEBHOOK_LEEWAY = 10;

    /** LiveKit refuses API secrets shorter than this. */
    private const MIN_SECRET_BYTES = 32;

    public function __construct(
        private ?string $url = null,
        private ?string $apiKey = null,
        #[SensitiveParameter] private ?string $apiSecret = null,
    ) {
        $this->url ??= config('anis_rtc.livekit.url');
        $this->apiKey ??= config('anis_rtc.livekit.api_key');
        $this->apiSecret ??= config('anis_rtc.livekit.api_secret');
    }

    public function createRoom(string $room, int $emptyTimeoutSeconds, int $maxParticipants, string $metadata): RtcCall
    {
        return $this->call('CreateRoom', ['name' => $room, 'empty_timeout' => $emptyTimeoutSeconds, 'max_participants' => $maxParticipants, 'metadata' => $metadata], $room);
    }

    public function deleteRoom(string $room): RtcCall
    {
        return $this->call('DeleteRoom', ['room' => $room], $room);
    }

    public function listRooms(array $rooms): RtcCall
    {
        return $this->call('ListRooms', ['names' => array_values($rooms)]);
    }

    public function listParticipants(string $room): RtcCall
    {
        return $this->call('ListParticipants', ['room' => $room], $room);
    }

    public function updateParticipant(string $room, string $identity, array $permission): RtcCall
    {
        return $this->call('UpdateParticipant', ['room' => $room, 'identity' => $identity, 'permission' => [
            'can_subscribe' => $permission['can_subscribe'], 'can_publish' => $permission['can_publish'],
            'can_publish_data' => false, 'can_publish_sources' => array_values($permission['sources']),
        ]], $room);
    }

    public function removeParticipant(string $room, string $identity): RtcCall
    {
        return $this->call('RemoveParticipant', ['room' => $room, 'identity' => $identity], $room);
    }

    public function updateRoomMetadata(string $room, string $metadata): RtcCall
    {
        return $this->call('UpdateRoomMetadata', ['room' => $room, 'metadata' => $metadata], $room);
    }

    public function connectToken(string $room, string $identity, int $ttlSeconds, ?string $joinId = null): string
    {
        $now = time();
        $claims = [
            'iss' => $this->apiKey, 'sub' => $identity, 'nbf' => $now - 5, 'exp' => $now + $ttlSeconds, 'jti' => bin2hex(random_bytes(8)),
            // No hidden, admin, recording or room-management grant exists in this builder.
            'video' => ['room' => $room, 'roomJoin' => true, 'canPublish' => false, 'canSubscribe' => false, 'canPublishData' => false, 'canPublishSources' => []],
        ];
        if ($joinId !== null) {
            $claims['metadata'] = json_encode(['j' => $joinId]);
        }

        return $this->sign($claims);
    }

    public function webhookClaims(string $authorization, string $rawBody): ?array
    {
        if (! $this->configured()) {
            return null;
        }
        $parts = explode('.', trim((string) preg_replace('/^Bearer\s+/i', '', trim($authorization))));
        if (count($parts) !== 3) {
            return null;
        }
        $header = self::decode($parts[0]);
        $claims = self::decode($parts[1]);
        $expected = self::base64Url(hash_hmac('sha256', $parts[0].'.'.$parts[1], (string) $this->apiSecret, true));
        if ($header === null || $claims === null || ($header['alg'] ?? null) !== 'HS256' || ! hash_equals($expected, $parts[2])) {
            return null;
        }
        $now = time();
        if (($claims['iss'] ?? null) !== $this->apiKey || ! is_int($claims['exp'] ?? null) || $claims['exp'] < $now - self::WEBHOOK_LEEWAY
            || (is_int($claims['nbf'] ?? null) && $claims['nbf'] > $now + self::WEBHOOK_LEEWAY)) {
            return null;
        }

        return hash_equals((string) ($claims['sha256'] ?? ''), base64_encode(hash('sha256', $rawBody, true))) ? $claims : null;
    }

    public function tokenClaims(string $token): ?array
    {
        if (! $this->configured()) {
            return null;
        }
        $parts = explode('.', $token);
        if (count($parts) !== 3) {
            return null;
        }
        $header = self::decode($parts[0]);
        $claims = self::decode($parts[1]);
        $expected = self::base64Url(hash_hmac('sha256', $parts[0].'.'.$parts[1], (string) $this->apiSecret, true));
        if ($header === null || $claims === null || ($header['alg'] ?? null) !== 'HS256' || ! hash_equals($expected, $parts[2])) {
            return null;
        }
        $now = time();
        if (($claims['iss'] ?? null) !== $this->apiKey || ! is_int($claims['exp'] ?? null) || $claims['exp'] <= $now
            || (is_int($claims['nbf'] ?? null) && $claims['nbf'] > $now + self::WEBHOOK_LEEWAY)) {
            return null;
        }

        return $claims;
    }

    public static function base64Url(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    /** @return array<string, mixed>|null */
    private static function decode(string $part): ?array
    {
        $json = json_decode((string) base64_decode(strtr($part, '-_', '+/'), true), true);

        return is_array($json) ? $json : null;
    }

    /** @param  array<string, mixed>  $claims */
    private function sign(array $claims): string
    {
        if (! $this->configured()) {
            throw new LogicException('The media server keys are not configured.');
        }
        $header = self::base64Url((string) json_encode(['alg' => 'HS256', 'typ' => 'JWT']));
        $payload = self::base64Url((string) json_encode($claims, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        return $header.'.'.$payload.'.'.self::base64Url(hash_hmac('sha256', $header.'.'.$payload, (string) $this->apiSecret, true));
    }

    private function configured(): bool
    {
        return is_string($this->apiKey) && $this->apiKey !== '' && is_string($this->apiSecret) && strlen($this->apiSecret) >= self::MIN_SECRET_BYTES;
    }

    /** A short-lived server token for the room service, scoped to one room when given. */
    private function serverToken(?string $room): string
    {
        $video = ['roomCreate' => true, 'roomList' => true, 'roomAdmin' => true];
        if ($room !== null) {
            $video['room'] = $room;
        }

        return $this->sign(['iss' => $this->apiKey, 'sub' => 'anis-server', 'nbf' => time() - 5, 'exp' => time() + 30, 'video' => $video]);
    }

    /** @param  array<string, mixed>  $body */
    private function call(string $method, array $body, ?string $room = null): RtcCall
    {
        if (DB::transactionLevel() > 0) {
            throw new LogicException('No media-server call is made inside a database transaction.');
        }
        if (! $this->configured()) {
            return new RtcCall(false, 0, null, 'not_configured', 0.0);
        }
        $started = microtime(true);
        try {
            $response = Http::connectTimeout(2)->timeout(5)->withToken($this->serverToken($room))
                ->withBody((string) json_encode((object) $body), 'application/json')
                ->post(rtrim((string) $this->url, '/').'/twirp/livekit.RoomService/'.$method);
            $json = $response->json();
            $message = is_array($json) && is_string($json['msg'] ?? null) ? substr($json['msg'], 0, 120) : 'http_'.$response->status();

            return new RtcCall($response->successful(), $response->status(), is_array($json) ? $json : null,
                $response->successful() ? null : $message, round((microtime(true) - $started) * 1000, 1));
        } catch (Throwable $failure) {
            return new RtcCall(false, 0, null, 'unreachable: '.class_basename($failure), round((microtime(true) - $started) * 1000, 1));
        }
    }
}
