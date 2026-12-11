<?php

namespace Tests\Feature\Rtc;

use App\Services\Rtc\LiveKitProvider;
use App\Services\Rtc\RtcProvider;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use LogicException;
use Tests\TestCase;

/**
 * The media-server adapter (B2): tokens (VER-UN-04), webhook verification (VER-UN-05) and
 * Twirp calls with the media server faked. The keys are random per test.
 */
class LiveKitProviderTest extends TestCase
{
    private string $secret;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->secret = bin2hex(random_bytes(24));
        config(['anis_rtc.livekit' => ['url' => 'http://127.0.0.1:7880', 'api_key' => 'APItestkey', 'api_secret' => $this->secret]]);
    }

    private function provider(): RtcProvider
    {
        return app(RtcProvider::class);
    }

    /** @return array{0: array<string, mixed>, 1: array<string, mixed>} */
    private function parts(string $jwt): array
    {
        [$header, $payload] = explode('.', $jwt);

        return [json_decode(base64_decode(strtr($header, '-_', '+/')), true), json_decode(base64_decode(strtr($payload, '-_', '+/')), true)];
    }

    /** @param  array<string, mixed>  $claims */
    private function jwt(array $claims, ?string $secret = null, string $alg = 'HS256'): string
    {
        $header = LiveKitProvider::base64Url(json_encode(['alg' => $alg, 'typ' => 'JWT']));
        $payload = LiveKitProvider::base64Url(json_encode($claims));

        return $header.'.'.$payload.'.'.LiveKitProvider::base64Url(hash_hmac('sha256', $header.'.'.$payload, $secret ?? $this->secret, true));
    }

    // --- VER-UN-04: tokens -------------------------------------------------------------------

    public function test_a_connect_token_joins_one_room_with_no_media_or_admin_permission(): void
    {
        $token = $this->provider()->connectToken('0123abcd-g1', 'identity-1', 30, 'join-id-1');

        [$header, $claims] = $this->parts($token);
        $this->assertSame(['alg' => 'HS256', 'typ' => 'JWT'], $header);
        $this->assertSame(['room' => '0123abcd-g1', 'roomJoin' => true, 'canPublish' => false, 'canSubscribe' => false, 'canPublishData' => false, 'canPublishSources' => []], $claims['video']);
        $this->assertSame(['APItestkey', 'identity-1', '{"j":"join-id-1"}'], [$claims['iss'], $claims['sub'], $claims['metadata']]);
        $this->assertEqualsWithDelta(time() + 30, $claims['exp'], 2);
        $this->assertLessThanOrEqual(time(), $claims['nbf']);
        $this->assertArrayNotHasKey('name', $claims);
        [$headerPart, $payloadPart, $signature] = explode('.', $token);
        $this->assertSame(LiveKitProvider::base64Url(hash_hmac('sha256', $headerPart.'.'.$payloadPart, $this->secret, true)), $signature);
    }

    public function test_no_token_is_signed_without_a_complete_key_pair(): void
    {
        foreach ([['api_key' => null], ['api_secret' => null], ['api_secret' => str_repeat('a', 31)]] as $broken) {
            config(['anis_rtc.livekit' => $broken + config('anis_rtc.livekit')]);
            try {
                $this->provider()->connectToken('room-g1', 'identity', 30);
                $this->fail('A token must not be signed.');
            } catch (LogicException $refused) {
                // The message names the problem only, never a key or a secret.
                $this->assertSame('The media server keys are not configured.', $refused->getMessage());
            }
            $this->assertSame('not_configured', $this->provider()->listRooms(['room-g1'])->error);
            config(['anis_rtc.livekit.api_key' => 'APItestkey', 'anis_rtc.livekit.api_secret' => $this->secret]);
        }
        Http::assertNothingSent();
    }

    // --- VER-UN-05: webhooks -----------------------------------------------------------------

    public function test_a_webhook_is_accepted_only_with_a_valid_signature_issuer_time_and_body_hash(): void
    {
        $body = '{"event":"room_finished","id":"EV_1","room":{"name":"room-g1"}}';
        $hash = base64_encode(hash('sha256', $body, true));
        $valid = ['iss' => 'APItestkey', 'nbf' => time() - 5, 'exp' => time() + 60, 'sha256' => $hash];

        $this->assertSame($hash, $this->provider()->webhookClaims($this->jwt($valid), $body)['sha256']);
        $this->assertNotNull($this->provider()->webhookClaims('Bearer '.$this->jwt($valid), $body));
        $refused = [
            'wrong key' => [$this->jwt($valid, bin2hex(random_bytes(24))), $body],
            'wrong body hash' => [$this->jwt($valid), $body.' '],
            'expired beyond the tolerance' => [$this->jwt(['exp' => time() - 11] + $valid), $body],
            'not yet valid beyond the tolerance' => [$this->jwt(['nbf' => time() + 11] + $valid), $body],
            'no expiry' => [$this->jwt(array_diff_key($valid, ['exp' => 0])), $body],
            'other issuer' => [$this->jwt(['iss' => 'APIother'] + $valid), $body],
            'other algorithm' => [$this->jwt($valid, alg: 'none'), $body],
            'malformed' => ['abc.def', $body],
        ];
        foreach ($refused as $case => [$authorization, $raw]) {
            $this->assertNull($this->provider()->webhookClaims($authorization, $raw), $case);
        }
        // Within the 10-second tolerance.
        $this->assertNotNull($this->provider()->webhookClaims($this->jwt(['exp' => time() - 9] + $valid), $body));
    }

    // --- Twirp calls -------------------------------------------------------------------------

    public function test_room_service_calls_post_twirp_with_a_short_lived_room_scoped_server_token(): void
    {
        Http::fake(['127.0.0.1:7880/twirp/livekit.RoomService/*' => Http::response(['rooms' => []])]);

        $calls = [
            fn () => $this->provider()->createRoom('room-g1', 30, 2, '{"v":1}'),
            fn () => $this->provider()->deleteRoom('room-g1'),
            fn () => $this->provider()->listParticipants('room-g1'),
            fn () => $this->provider()->updateParticipant('room-g1', 'id-1', ['can_subscribe' => true, 'can_publish' => true, 'sources' => ['MICROPHONE']]),
            fn () => $this->provider()->removeParticipant('room-g1', 'id-1'),
            fn () => $this->provider()->updateRoomMetadata('room-g1', '{"v":1}'),
        ];
        foreach ($calls as $call) {
            $this->assertTrue($call()->ok);
        }
        $this->assertTrue($this->provider()->listRooms(['room-g1'])->ok);

        $methods = [];
        Http::assertSent(function (Request $request) use (&$methods) {
            $methods[] = basename($request->url());
            [, $claims] = $this->parts(substr($request->header('Authorization')[0], 7));
            $this->assertLessThanOrEqual(time() + 30, $claims['exp']);
            $this->assertSame(['roomCreate' => true, 'roomList' => true, 'roomAdmin' => true], array_diff_key($claims['video'], ['room' => 0]));
            if (basename($request->url()) !== 'ListRooms') {
                $this->assertSame('room-g1', $claims['video']['room']);
            }

            return true;
        });
        $this->assertSame(['CreateRoom', 'DeleteRoom', 'ListParticipants', 'UpdateParticipant', 'RemoveParticipant', 'UpdateRoomMetadata', 'ListRooms'], $methods);
        Http::assertSent(fn (Request $request) => basename($request->url()) === 'UpdateParticipant'
            && $request->data()['permission'] === ['can_subscribe' => true, 'can_publish' => true, 'can_publish_data' => false, 'can_publish_sources' => ['MICROPHONE']]);
    }

    public function test_failures_are_reported_without_tokens_or_secrets(): void
    {
        Log::spy();
        Http::fake(['*/DeleteRoom' => Http::response(['code' => 'not_found', 'msg' => 'room not found'], 404), '*/ListRooms' => fn () => throw new ConnectionException('refused')]);

        $failed = $this->provider()->deleteRoom('room-g1');
        $unreachable = $this->provider()->listRooms(['room-g1']);

        $this->assertSame([false, 404, 'room not found'], [$failed->ok, $failed->status, $failed->error]);
        $this->assertSame([false, 0, 'unreachable: ConnectionException'], [$unreachable->ok, $unreachable->status, $unreachable->error]);
        $this->assertStringNotContainsString($this->secret, json_encode([$failed, $unreachable]));
        Log::shouldNotHaveReceived('error');
    }

    public function test_no_call_is_made_inside_a_database_transaction(): void
    {
        $this->expectException(LogicException::class);

        DB::transaction(fn () => $this->provider()->listRooms(['room-g1']));
    }
}
