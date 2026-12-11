<?php

namespace App\Services\Rtc;

use LogicException;

/**
 * The signed deadline record kept in the media server's own room metadata (ANIS-RTC-005 10.1,
 * RTC-DEC-17), so that the deadline agent beside the media server ends a meeting without ANIS,
 * its database or the network between them. Ported from the RTC-04 PoC (`App\Poc\DeadlineRecord`,
 * PoC-verified) in the same v1 format the PoC agent reads:
 * - the MAC covers "v1|room|gen|deadline|seq|iat" with a key that is not a media-server API key,
 *   so holding the API key alone does not move a deadline; the key must differ from the API
 *   secret and be at least 32 bytes;
 * - the media room is named "<room_name>-g<generation>" (BookingRtcSession::mediaRoom()), which
 *   the agent checks against the record's generation;
 * - a higher sequence replaces a lower one; the agent ignores a lower one.
 * The PoC's fault injection is gone: tests fake the media server's HTTP API instead.
 */
class DeadlineRecord
{
    private const MIN_KEY_BYTES = 32;

    public function __construct(private RtcProvider $provider) {}

    public static function mac(string $room, int $generation, int $deadline, int $sequence, int $issuedAt, string $key): string
    {
        return hash_hmac('sha256', "v1|{$room}|{$generation}|{$deadline}|{$sequence}|{$issuedAt}", $key);
    }

    /** The two trailing fields are a display hint for the pages; they are not signed. */
    public function encode(string $room, int $generation, int $deadline, int $sequence, int $issuedAt, int $extendedSeconds = 0): string
    {
        return (string) json_encode([
            'v' => 1, 'room' => $room, 'gen' => $generation, 'deadline' => $deadline, 'seq' => $sequence, 'iat' => $issuedAt,
            'mac' => self::mac($room, $generation, $deadline, $sequence, $issuedAt, $this->key()),
            'effective_ends_at' => $deadline, 'extended_minutes' => intdiv($extendedSeconds, 60),
        ]);
    }

    /**
     * The record's signed fields when it is well formed, correctly signed and belongs to $room;
     * otherwise null. The same checks the agent applies.
     *
     * @return array{room: string, gen: int, deadline: int, seq: int, iat: int}|null
     */
    public function verify(?string $record, string $room): ?array
    {
        $fields = json_decode((string) $record, true);
        if (! is_array($fields) || ($fields['v'] ?? null) !== 1 || ! is_string($fields['room'] ?? null) || ! is_string($fields['mac'] ?? null)) {
            return null;
        }
        foreach (['gen', 'deadline', 'seq', 'iat'] as $name) {
            if (! is_int($fields[$name] ?? null) || $fields[$name] < 0) {
                return null;
            }
        }
        $expected = self::mac($fields['room'], $fields['gen'], $fields['deadline'], $fields['seq'], $fields['iat'], $this->key());
        if (! hash_equals($expected, $fields['mac']) || $fields['room'] !== $room || ! str_ends_with($room, '-g'.$fields['gen'])) {
            return null;
        }

        return ['room' => $fields['room'], 'gen' => $fields['gen'], 'deadline' => $fields['deadline'], 'seq' => $fields['seq'], 'iat' => $fields['iat']];
    }

    /**
     * Write the record and read it back. True only when the media server holds exactly this
     * record (ANIS-RTC-005 7.2 step 2): an accepted write that cannot be read back is not confirmed.
     */
    public function write(string $room, int $generation, int $deadline, int $sequence, int $extendedSeconds, ?int $now = null): bool
    {
        $record = $this->encode($room, $generation, $deadline, $sequence, $now ?? time(), $extendedSeconds);

        return $this->provider->updateRoomMetadata($room, $record)->ok && $this->confirm($room, $record);
    }

    /**
     * Deadline and sequence of the valid record the media server holds for a room; null when
     * the room or a valid record is absent; false when the server did not answer.
     *
     * @return array{deadline: int, seq: int}|false|null
     */
    public function stored(string $room): array|false|null
    {
        $list = $this->provider->listRooms([$room]);
        if (! $list->ok) {
            return false;
        }
        $fields = $this->verify($this->metadataOf($list, $room), $room);

        return $fields === null ? null : ['deadline' => $fields['deadline'], 'seq' => $fields['seq']];
    }

    public function confirm(string $room, string $record): bool
    {
        $list = $this->provider->listRooms([$room]);
        $stored = $list->ok ? $this->metadataOf($list, $room) : null;

        return is_string($stored) && hash_equals($record, $stored);
    }

    private function metadataOf(RtcCall $list, string $room): ?string
    {
        foreach ($list->json['rooms'] ?? [] as $listed) {
            if (($listed['name'] ?? null) === $room) {
                return is_string($listed['metadata'] ?? null) ? $listed['metadata'] : null;
            }
        }

        return null;
    }

    private function key(): string
    {
        $key = config('anis_rtc.deadline_key');
        if (! is_string($key) || strlen($key) < self::MIN_KEY_BYTES || hash_equals((string) config('anis_rtc.livekit.api_secret'), $key)) {
            throw new LogicException('The deadline record key is missing, too short, or equal to the media server secret.');
        }

        return $key;
    }
}
