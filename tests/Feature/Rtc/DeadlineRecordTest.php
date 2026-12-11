<?php

namespace Tests\Feature\Rtc;

use App\Models\BookingRtcSession;
use App\Services\Rtc\DeadlineRecord;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use LogicException;
use Tests\TestCase;

/**
 * The signed deadline record (VER-UN-03): format, MAC, sequence, tampering, and the write that
 * is confirmed only by reading it back from the media server (faked).
 */
class DeadlineRecordTest extends TestCase
{
    private const ROOM = '0123456789abcdef0123456789abcdef-g2';

    private string $key;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->key = bin2hex(random_bytes(24));
        config(['anis_rtc.livekit' => ['url' => 'http://127.0.0.1:7880', 'api_key' => 'APItestkey', 'api_secret' => bin2hex(random_bytes(24))], 'anis_rtc.deadline_key' => $this->key]);
    }

    private function records(): DeadlineRecord
    {
        return app(DeadlineRecord::class);
    }

    public function test_the_record_is_the_v1_format_the_agent_verifies(): void
    {
        $record = json_decode($this->records()->encode(self::ROOM, 2, 1_800_000_900, 3, 1_800_000_000, 600), true);

        $this->assertSame(['v', 'room', 'gen', 'deadline', 'seq', 'iat', 'mac', 'effective_ends_at', 'extended_minutes'], array_keys($record));
        $this->assertSame(hash_hmac('sha256', 'v1|'.self::ROOM.'|2|1800000900|3|1800000000', $this->key), $record['mac']);
        $this->assertSame(10, $record['extended_minutes']);
        $this->assertSame(['room' => self::ROOM, 'gen' => 2, 'deadline' => 1_800_000_900, 'seq' => 3, 'iat' => 1_800_000_000],
            $this->records()->verify(json_encode($record), self::ROOM));
    }

    public function test_a_tampered_foreign_or_malformed_record_is_refused(): void
    {
        $record = json_decode($this->records()->encode(self::ROOM, 2, 1_800_000_900, 3, 1_800_000_000), true);
        $cases = [
            'later deadline' => ['deadline' => 1_800_009_999] + $record,
            'higher sequence' => ['seq' => 4] + $record,
            'other generation' => ['gen' => 1] + $record,
            'other version' => ['v' => 2] + $record,
            'negative value' => ['iat' => -1] + $record,
            'string number' => ['deadline' => '1800000900'] + $record,
            'no mac' => array_diff_key($record, ['mac' => 0]),
        ];
        foreach ($cases as $case => $tampered) {
            $this->assertNull($this->records()->verify(json_encode($tampered), self::ROOM), $case);
        }
        $this->assertNull($this->records()->verify(json_encode($record), str_replace('-g2', '-g3', self::ROOM)), 'other room');
        $this->assertNull($this->records()->verify('not json', self::ROOM));
        $this->assertNull($this->records()->verify(null, self::ROOM));

        // Signed with another key, for example the media server secret.
        config(['anis_rtc.deadline_key' => bin2hex(random_bytes(24))]);
        $this->assertNull($this->records()->verify(json_encode($record), self::ROOM));
    }

    public function test_the_key_must_be_set_long_and_not_the_media_server_secret(): void
    {
        foreach ([null, str_repeat('k', 31), config('anis_rtc.livekit.api_secret')] as $key) {
            config(['anis_rtc.deadline_key' => $key]);
            try {
                $this->records()->encode(self::ROOM, 2, 1, 1, 1);
                $this->fail('The record must not be signed.');
            } catch (LogicException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_a_write_is_confirmed_only_when_the_media_server_holds_the_identical_record(): void
    {
        $held = null;
        $keeps = true;
        Http::fake([
            '*/UpdateRoomMetadata' => function (Request $request) use (&$held, &$keeps) {
                $held = $keeps ? $request->data()['metadata'] : '{"v":1}';

                return Http::response([]);
            },
            '*/ListRooms' => function () use (&$held) {
                return Http::response(['rooms' => [['name' => self::ROOM, 'metadata' => $held]]]);
            },
        ]);

        $this->assertTrue($this->records()->write(self::ROOM, 2, 1_800_000_900, 3, 0, 1_800_000_000));
        $this->assertSame(['deadline' => 1_800_000_900, 'seq' => 3], $this->records()->stored(self::ROOM));

        // The server answers but holds something else: not confirmed.
        $keeps = false;
        $this->assertFalse($this->records()->write(self::ROOM, 2, 1_800_000_960, 4, 60));
        $this->assertNull($this->records()->stored(self::ROOM));
    }

    public function test_an_unreachable_or_refusing_media_server_confirms_nothing(): void
    {
        Http::fake(['*/UpdateRoomMetadata' => Http::response(['msg' => 'room not found'], 404), '*/ListRooms' => Http::response([], 503)]);

        $this->assertFalse($this->records()->write(self::ROOM, 2, 1_800_000_900, 3, 0));
        $this->assertFalse($this->records()->stored(self::ROOM));
    }

    public function test_the_media_room_name_carries_the_generation(): void
    {
        $generation = (new BookingRtcSession)->forceFill(['room_name' => '0123456789abcdef0123456789abcdef', 'generation' => 2]);

        $this->assertSame(self::ROOM, $generation->mediaRoom());
    }
}
