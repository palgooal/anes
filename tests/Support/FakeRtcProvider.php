<?php

namespace Tests\Support;

use App\Services\Rtc\LiveKitProvider;
use App\Services\Rtc\RtcCall;
use App\Services\Rtc\RtcProvider;
use Closure;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * An in-memory media server for tests: rooms, room metadata and participants, with switchable
 * failures. Tokens are signed and verified by the real LiveKitProvider with test keys, so the
 * token checks are the production code. It refuses a call made inside a transaction opened after
 * it was created, as the real adapter refuses any (ANIS-RTC-005 6.5). Not a media server: it
 * proves the application's decisions, never the media path.
 */
class FakeRtcProvider implements RtcProvider
{
    /** @var array<string, array{metadata: string, participants: array<string, array<string, mixed>>}> */
    public array $rooms = [];

    /** Room metadata writes fail (an unconfirmed deadline record). */
    public bool $failMetadata = false;

    /** Only the next N metadata writes fail. */
    public int $failNextMetadataWrites = 0;

    /** Writes succeed while the read-back returns something else (lost or overwritten write). */
    public bool $loseMetadata = false;

    /** Every call fails (media server unreachable). */
    public bool $down = false;

    /**
     * A file path: CreateRoom writes "<path>-paused" and waits for "<path>-resume", so a test can
     * act between a join's two transactions (VER-DB-11). The pause is in this fake, not in ANIS.
     */
    public ?string $pauseOnCreate = null;

    /** @var list<string> */
    public array $calls = [];

    /**
     * Called before each ListParticipants answer with the call's number, so a test can act between
     * two reads of one sweep (a concurrent R4 or a new connection). The hook is in this fake only.
     *
     * @var (Closure(int): void)|null
     */
    public ?Closure $onList = null;

    public int $listCalls = 0;

    private LiveKitProvider $signer;

    private int $baseLevel;

    public function __construct(string $apiKey, string $apiSecret)
    {
        $this->signer = new LiveKitProvider('http://127.0.0.1:9', $apiKey, $apiSecret);
        $this->baseLevel = DB::transactionLevel();
    }

    /**
     * A connection the media server reports for $identity, carrying the join id of its token. A
     * new connection of the same identity replaces the older one, as on the media server. With
     * $joinedAtMs the join time is reported as protobuf JSON does (an int64 string).
     */
    public function connect(string $room, string $identity, string $sid, ?string $joinId, ?int $joinedAtMs = null): void
    {
        $this->rooms[$room]['participants'][$identity] = ['sid' => $sid, 'identity' => $identity, 'metadata' => $joinId === null ? '' : json_encode(['j' => $joinId]), 'permission' => null]
            + ($joinedAtMs === null ? [] : ['joined_at' => (string) intdiv($joinedAtMs, 1000), 'joined_at_ms' => (string) $joinedAtMs]);
    }

    public function createRoom(string $room, int $emptyTimeoutSeconds, int $maxParticipants, string $metadata): RtcCall
    {
        if ($this->fails('CreateRoom')) {
            return $this->failed();
        }
        if ($this->pauseOnCreate !== null) {
            touch($this->pauseOnCreate.'-paused');
            $deadline = microtime(true) + 20;
            while (! file_exists($this->pauseOnCreate.'-resume') && microtime(true) < $deadline) {
                clearstatcache();
                usleep(10000);
            }
        }
        $this->rooms[$room] ??= ['metadata' => $this->failMetadata ? '' : $metadata, 'participants' => []];

        return $this->ok(['name' => $room]);
    }

    public function deleteRoom(string $room): RtcCall
    {
        if ($this->fails('DeleteRoom')) {
            return $this->failed();
        }
        unset($this->rooms[$room]);

        return $this->ok([]);
    }

    public function listRooms(array $rooms): RtcCall
    {
        if ($this->fails('ListRooms')) {
            return $this->failed();
        }
        $listed = [];
        foreach ($rooms as $room) {
            if (isset($this->rooms[$room])) {
                $listed[] = ['name' => $room, 'metadata' => $this->loseMetadata ? '' : $this->rooms[$room]['metadata']];
            }
        }

        return $this->ok(['rooms' => $listed]);
    }

    public function listParticipants(string $room): RtcCall
    {
        if ($this->fails('ListParticipants')) {
            return $this->failed();
        }
        $this->listCalls++;
        if ($this->onList !== null) {
            ($this->onList)($this->listCalls);
        }

        return $this->ok(['participants' => array_values($this->rooms[$room]['participants'] ?? [])]);
    }

    public function updateParticipant(string $room, string $identity, array $permission): RtcCall
    {
        if ($this->fails('UpdateParticipant') || ! isset($this->rooms[$room]['participants'][$identity])) {
            return $this->failed();
        }
        $this->rooms[$room]['participants'][$identity]['permission'] = $permission;

        return $this->ok([]);
    }

    public function removeParticipant(string $room, string $identity): RtcCall
    {
        if ($this->fails('RemoveParticipant')) {
            return $this->failed();
        }
        unset($this->rooms[$room]['participants'][$identity]);

        return $this->ok([]);
    }

    public function updateRoomMetadata(string $room, string $metadata): RtcCall
    {
        if ($this->fails('UpdateRoomMetadata') || $this->failMetadata || ! isset($this->rooms[$room])) {
            return $this->failed();
        }
        if ($this->failNextMetadataWrites > 0) {
            $this->failNextMetadataWrites--;

            return $this->failed();
        }
        $this->rooms[$room]['metadata'] = $metadata;

        return $this->ok([]);
    }

    public function connectToken(string $room, string $identity, int $ttlSeconds, ?string $joinId = null): string
    {
        return $this->signer->connectToken($room, $identity, $ttlSeconds, $joinId);
    }

    public function webhookClaims(string $authorization, string $rawBody): ?array
    {
        return $this->signer->webhookClaims($authorization, $rawBody);
    }

    public function tokenClaims(string $token): ?array
    {
        return $this->signer->tokenClaims($token);
    }

    private function fails(string $method): bool
    {
        if (DB::transactionLevel() > $this->baseLevel) {
            throw new LogicException('No media-server call is made inside a database transaction.');
        }
        $this->calls[] = $method;

        return $this->down;
    }

    private function ok(array $json): RtcCall
    {
        return new RtcCall(true, 200, $json, null, 0.1);
    }

    private function failed(): RtcCall
    {
        return new RtcCall(false, 503, null, 'unavailable', 0.1);
    }
}
