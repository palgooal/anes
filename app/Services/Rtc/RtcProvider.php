<?php

namespace App\Services\Rtc;

/**
 * The media server as ANIS uses it (ANIS-RTC-005 4.1, 9): rooms, participants, room metadata,
 * access tokens and webhook verification. It isolates LiveKit so that it can move to another
 * host (D-10-C07). No call is made while database locks are held (6.5).
 */
interface RtcProvider
{
    public function createRoom(string $room, int $emptyTimeoutSeconds, int $maxParticipants, string $metadata): RtcCall;

    public function deleteRoom(string $room): RtcCall;

    /** @param  list<string>  $rooms */
    public function listRooms(array $rooms): RtcCall;

    public function listParticipants(string $room): RtcCall;

    /**
     * @param  array{can_subscribe: bool, can_publish: bool, sources: list<string>}  $permission
     */
    public function updateParticipant(string $room, string $identity, array $permission): RtcCall;

    public function removeParticipant(string $room, string $identity): RtcCall;

    public function updateRoomMetadata(string $room, string $metadata): RtcCall;

    /**
     * A connect-only access token: room join only, no publish, no subscribe, no data. Media
     * permissions are granted to the one activated connection afterwards (8.3).
     */
    public function connectToken(string $room, string $identity, int $ttlSeconds, ?string $joinId = null): string;

    /**
     * The claims of a webhook whose JWT and body hash are valid, or null (CONTRACTS 4).
     *
     * @return array<string, mixed>|null
     */
    public function webhookClaims(string $authorization, string $rawBody): ?array;

    /**
     * The claims of an access token signed with this server's key pair and not expired, or
     * null. Used by pre-admission (8.2), which never trusts a token alone.
     *
     * @return array<string, mixed>|null
     */
    public function tokenClaims(string $token): ?array;
}
