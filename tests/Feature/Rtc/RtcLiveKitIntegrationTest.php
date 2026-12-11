<?php

namespace Tests\Feature\Rtc;

use App\Models\Booking;
use App\Models\BookingRtcSession;
use App\Services\Rtc\DeadlineRecord;
use App\Services\Rtc\RtcActivation;
use App\Services\Rtc\RtcEnforcer;
use App\Services\Rtc\RtcFallback;
use App\Services\Rtc\RtcJoin;
use App\Services\Rtc\RtcMeetingState;
use App\Services\Rtc\RtcProvider;
use App\Services\Rtc\RtcRefused;
use App\Services\Rtc\RtcWebhook;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\Support\RemovesRowsBlockingRollback;
use Tests\Support\RtcMeetingFixture;
use Tests\TestCase;

/**
 * B11, local integration with a real LiveKit 1.13.11 (VER-IT-01 to 04). Runs only when the local
 * stack is up and named in the environment, and only on the isolated MariaDB test database, which
 * the ANIS process behind Caddy shares:
 *
 * - RTC_IT_LIVEKIT, RTC_IT_API_KEY, RTC_IT_API_SECRET, RTC_IT_DEADLINE_KEY: the local media server
 *   (auto_create false, loopback only) and its test keys;
 * - RTC_IT_WEBHOOK_DIR: where a capture server stores the webhooks that server posts;
 * - RTC_IT_CADDY_PORT and RTC_IT_ANIS_PORT: Caddy with forward_auth, and the port this test serves
 *   ANIS on for it; RTC_IT_AGENT_SCRIPT: the RTC-04 deadline agent, run unchanged; RTC_IT_AGENT_ROOT:
 *   a folder holding that agent's test keys and logs.
 *
 * Participants connect over the real signalling WebSocket. No browser and no media track is
 * involved: what is checked is what the media server itself grants, refuses and deletes. It does
 * not replace the tests on Linux, over the Internet or with real devices (VER-LNX, VER-NET).
 */
class RtcLiveKitIntegrationTest extends TestCase
{
    use DatabaseMigrations;
    use RemovesRowsBlockingRollback;
    use RtcMeetingFixture;

    private const REASON = 'Integration test reason for the meeting.';

    /** @var list<resource> */
    private array $processes = [];

    /** @var list<resource> */
    private array $sockets = [];

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('RTC_IT_LIVEKIT') === false || ! in_array(DB::connection()->getDriverName(), ['mariadb', 'mysql'], true)) {
            $this->markTestSkipped('Needs the local LiveKit stack (RTC_IT_*) and the isolated MariaDB test database.');
        }
        $this->setUpMeeting();
        // The real media server, its test keys, and the real clock: the media server and the agent read it.
        $this->app->forgetInstance(RtcProvider::class);
        config([
            'anis_rtc.livekit.url' => getenv('RTC_IT_LIVEKIT'), 'anis_rtc.livekit.api_key' => getenv('RTC_IT_API_KEY'),
            'anis_rtc.livekit.api_secret' => getenv('RTC_IT_API_SECRET'), 'anis_rtc.deadline_key' => getenv('RTC_IT_DEADLINE_KEY'),
        ]);
        $this->travelBack();
    }

    protected function tearDown(): void
    {
        foreach ($this->sockets as $socket) {
            @fclose($socket);
        }
        foreach ($this->processes as $process) {
            proc_terminate($process);
            proc_close($process);
        }
        $this->removeRowsBlockingRollback();
        parent::tearDown();
    }

    /** A meeting that started a minute ago and ends $seconds from now. */
    private function runningMeeting(int $seconds = 600): Booking
    {
        $now = CarbonImmutable::now('UTC')->startOfSecond();
        $booking = Booking::factory()->create([
            'service_id' => $this->service->id, 'reserved_provider_id' => $this->provider->id, 'user_id' => $this->patient->id,
            'status' => 'confirmed', 'confirmed_at' => $now, 'reference' => 'ANS-'.strtoupper(Str::random(8)), 'assigned_at' => $now, 'is_demo' => true,
            'starts_at' => $now->subMinute(), 'ends_at' => $now->addSeconds($seconds), 'duration_minutes' => 60, 'buffer_minutes' => 10,
        ]);
        BookingRtcSession::factory()->create(['booking_id' => $booking->id, 'scheduled_ends_at' => $booking->ends_at, 'effective_ends_at' => $booking->ends_at]);

        return $booking;
    }

    /**
     * Open the signalling WebSocket. Returns the HTTP status of the upgrade and the open socket.
     *
     * @param  array<string, string>  $headers
     * @return array{status: int, socket: resource}
     */
    private function signal(int $port, string $token, array $headers = []): array
    {
        $socket = stream_socket_client('tcp://127.0.0.1:'.$port, $code, $message, 5);
        $this->assertIsResource($socket, $message);
        $this->sockets[] = $socket;
        stream_set_timeout($socket, 5);
        $request = 'GET /rtc?access_token='.$token."&auto_subscribe=1&protocol=15&sdk=js&version=2.9.0 HTTP/1.1\r\nHost: ".($headers['Host'] ?? '127.0.0.1:'.$port)."\r\n"
            ."Upgrade: websocket\r\nConnection: Upgrade\r\nSec-WebSocket-Key: ".base64_encode(random_bytes(16))."\r\nSec-WebSocket-Version: 13\r\n";
        foreach (array_diff_key($headers, ['Host' => true]) as $name => $value) {
            $request .= $name.': '.$value."\r\n";
        }
        fwrite($socket, $request."\r\n");
        $response = '';
        while (! str_contains($response, "\r\n\r\n") && ($byte = fread($socket, 1)) !== false && $byte !== '') {
            $response .= $byte;
        }
        preg_match('#^HTTP/1\.1 (\d{3})#', $response, $status);

        return ['status' => (int) ($status[1] ?? 0), 'socket' => $socket];
    }

    /** Whether the server closes the WebSocket within $seconds (close frame or end of stream). */
    private function closedByServer($socket, int $seconds = 15): bool
    {
        $deadline = microtime(true) + $seconds;
        stream_set_timeout($socket, 1);
        while (microtime(true) < $deadline) {
            $head = fread($socket, 2);
            if ($head === false || ($head === '' && feof($socket))) {
                return true;
            }
            if (strlen($head) < 2) {
                continue;
            }
            $length = ord($head[1]) & 0x7F;
            $length = $length === 126 ? unpack('n', fread($socket, 2))[1] : ($length === 127 ? unpack('J', fread($socket, 8))[1] : $length);
            for ($read = 0; $read < $length && ! feof($socket);) {
                $read += strlen((string) fread($socket, min(8192, $length - $read)));
            }
            if ((ord($head[0]) & 0x0F) === 0x8) {
                return true;
            }
        }

        return false;
    }

    /** @return array<string, mixed>|null The listed participant with that identity, waiting until it appears. */
    private function participant(string $room, string $identity, int $seconds = 8): ?array
    {
        $deadline = microtime(true) + $seconds;
        do {
            $listed = app(RtcProvider::class)->listParticipants($room);
            foreach ($listed->json['participants'] ?? [] as $participant) {
                if (($participant['identity'] ?? null) === $identity) {
                    return $participant;
                }
            }
            usleep(200000);
        } while (microtime(true) < $deadline);

        return null;
    }

    private function mediaPort(): int
    {
        return (int) parse_url((string) getenv('RTC_IT_LIVEKIT'), PHP_URL_PORT);
    }

    private function roomListed(string $room): bool
    {
        $listed = app(RtcProvider::class)->listRooms([$room]);
        $this->assertTrue($listed->ok, 'The media server did not answer ListRooms.');

        return collect($listed->json['rooms'] ?? [])->contains(fn ($candidate) => ($candidate['name'] ?? null) === $room);
    }

    /** @param  array<string, mixed>  $participant */
    private function may(array $participant, string $permission): bool
    {
        $granted = $participant['permission'] ?? [];

        return ($granted[$permission] ?? $granted[Str::snake($permission)] ?? false) === true;
    }

    private function startAnis(): void
    {
        $port = (int) getenv('RTC_IT_ANIS_PORT');
        $environment = getenv() + [
            'RTC_ENABLED' => 'true', 'RTC_LIVEKIT_URL' => getenv('RTC_IT_LIVEKIT'), 'RTC_LIVEKIT_API_KEY' => getenv('RTC_IT_API_KEY'),
            'RTC_LIVEKIT_API_SECRET' => getenv('RTC_IT_API_SECRET'), 'RTC_DEADLINE_KEY' => getenv('RTC_IT_DEADLINE_KEY'),
            'RTC_HOST_ANIS' => 'anis.example.test', 'RTC_HOST_RTC' => 'rtc.example.test', 'RTC_HOST_TURN' => 'turn.example.test',
            'APP_ENV' => 'testing', 'CACHE_STORE' => 'array', 'SESSION_DRIVER' => 'array',
        ];
        $process = proc_open([PHP_BINARY, '-S', '127.0.0.1:'.$port, '-t', public_path(), base_path('vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php')],
            [1 => ['file', 'NUL', 'w'], 2 => ['file', 'NUL', 'w']], $pipes, public_path(), $environment);
        $this->assertIsResource($process);
        $this->processes[] = $process;
        $deadline = microtime(true) + 10;
        while (@fsockopen('127.0.0.1', $port) === false) {
            $this->assertLessThan($deadline, microtime(true), 'ANIS did not start.');
            usleep(100000);
        }
    }

    public function test_it01_join_media_withheld_until_r4_then_a_verified_end_the_room_cannot_come_back(): void
    {
        $meeting = $this->runningMeeting();
        $joined = app(RtcJoin::class)->join($meeting->id, $this->guide, 'guide-session', null, hash('sha256', 'nonce'));
        $generation = $this->generationOf($meeting);
        $room = $generation->mediaRoom();
        $this->assertTrue($this->roomListed($room));

        // Connected with the connect-only token: listed by the media server, with nothing to publish or receive.
        $this->assertSame(101, $this->signal($this->mediaPort(), $joined['token'])['status']);
        $participant = $this->participant($room, $generation->provider_identity);
        $this->assertNotNull($participant, 'The connection did not reach the room.');
        $this->assertFalse($this->may($participant, 'canPublish'));
        $this->assertFalse($this->may($participant, 'canSubscribe'));
        $this->assertFalse($this->may($participant, 'canPublishData'));

        // R4 with the real connection id: the media server now grants publish and subscribe.
        $permissions = app(RtcActivation::class)->activate($joined['join_id'], $this->guide, 'guide-session', $participant['sid'])['permissions'];
        $this->assertSame(['camera', 'microphone'], $permissions['publish']);
        $granted = $this->participant($room, $generation->provider_identity);
        $this->assertTrue($this->may($granted, 'canPublish'));
        $this->assertTrue($this->may($granted, 'canSubscribe'));

        // The administrator ends it: verified absent on the real server, the connection closed.
        $socket = $this->sockets[0];
        $this->assertSame(['state' => 'ended', 'verified' => true], app(RtcFallback::class)->endMeeting($this->admin, $meeting->id, self::REASON));
        $this->assertFalse($this->roomListed($room));
        $this->assertTrue($this->closedByServer($socket), 'The connection stayed open after the room was deleted.');

        // The same token cannot bring the room back: auto_create is off.
        $this->signal($this->mediaPort(), $joined['token']);
        usleep(500000);
        $this->assertFalse($this->roomListed($room));
    }

    public function test_it02_the_deadline_record_is_read_back_and_the_agent_ends_the_room_without_anis(): void
    {
        $meeting = $this->runningMeeting(6);
        app(RtcJoin::class)->join($meeting->id, $this->guide, 'guide-session', null, hash('sha256', 'nonce'));
        $generation = $this->generationOf($meeting);
        $room = $generation->mediaRoom();

        $listed = collect(app(RtcProvider::class)->listRooms([$room])->json['rooms'] ?? [])->firstWhere('name', $room);
        $record = app(DeadlineRecord::class)->verify($listed['metadata'] ?? null, $room);
        $this->assertSame([$generation->effective_ends_at->getTimestamp(), 1], [$record['deadline'], $record['gen']]);

        // The deadline agent of the PoC, unchanged, with this test's keys; ANIS's enforcer does not run.
        $root = (string) getenv('RTC_IT_AGENT_ROOT');
        $agent = proc_open(['node', (string) getenv('RTC_IT_AGENT_SCRIPT'), $root], [1 => ['file', 'NUL', 'w'], 2 => ['file', 'NUL', 'w']], $pipes, $root.'/agent',
            getenv() + ['AGENT_LIVEKIT_HTTP' => getenv('RTC_IT_LIVEKIT')]);
        $this->assertIsResource($agent);
        $this->processes[] = $agent;
        $deadline = microtime(true) + 30;
        while ($this->roomListed($room) && microtime(true) < $deadline) {
            usleep(250000);
        }
        $this->assertFalse($this->roomListed($room), 'The agent did not end the room at its deadline.');
        $this->assertGreaterThanOrEqual($generation->effective_ends_at->getTimestamp(), time() + 2, 'The room ended before its deadline.');
        $this->assertSame('live', $this->generationOf($meeting)->status);

        // ANIS's enforcer then records the verified end; the room is gone already.
        $this->assertSame(1, app(RtcEnforcer::class)->run()['ended']);
        $this->assertSame(['ended', 'deadline'], [$this->generationOf($meeting)->status, $this->generationOf($meeting)->end_reason]);
    }

    public function test_it03_webhooks_signed_by_the_real_server_are_verified_and_tampering_is_refused(): void
    {
        $directory = (string) getenv('RTC_IT_WEBHOOK_DIR');
        $before = glob($directory.'/*.json');
        $meeting = $this->runningMeeting();
        $joined = app(RtcJoin::class)->join($meeting->id, $this->guide, 'guide-session', null, hash('sha256', 'nonce'));
        $generation = $this->generationOf($meeting);
        $this->signal($this->mediaPort(), $joined['token']);
        $this->participant($generation->mediaRoom(), $generation->provider_identity);
        // room_finished follows the room's deletion. A connection that never completes ICE sends no
        // participant_joined: that event needs a real client (VER-LNX, devices).
        app(RtcFallback::class)->endMeeting($this->admin, $meeting->id, self::REASON);

        $deadline = microtime(true) + 15;
        do {
            usleep(300000);
            $captured = collect(array_diff(glob($directory.'/*.json'), $before))->map(fn (string $file) => json_decode(file_get_contents($file), true))
                ->filter(fn (array $hook) => str_contains($hook['body'], $generation->mediaRoom()));
            $kinds = $captured->map(fn (array $hook) => json_decode($hook['body'], true)['event'] ?? null)->all();
        } while (! (in_array('room_started', $kinds, true) && in_array('room_finished', $kinds, true)) && microtime(true) < $deadline);
        $this->assertContains('room_finished', $kinds, 'The media server posted no room_finished for the room.');

        $webhook = app(RtcWebhook::class);
        foreach ($captured as $hook) {
            $this->assertSame('stored', $webhook->receive($hook['authorization'], $hook['body'])['outcome']);
            $this->assertSame('duplicate', $webhook->receive($hook['authorization'], $hook['body'])['outcome']);
            $this->assertSame('invalid', $webhook->receive($hook['authorization'], $hook['body'].' ')['outcome']);
        }
        $stored = DB::table('rtc_session_events')->where('source', 'webhook')->where('booking_rtc_session_id', $generation->id)->pluck('event')->all();
        $this->assertContains('room_started', $stored);
        $this->assertContains('room_finished', $stored);
        // Neither the identity nor a token reaches the stored rows.
        $this->assertStringNotContainsString($generation->provider_identity, DB::table('rtc_session_events')->where('source', 'webhook')->get()->toJson());
    }

    public function test_it04_caddy_admits_signalling_only_through_anis_and_a_token_is_not_reusable(): void
    {
        $this->startAnis();
        $caddy = (int) getenv('RTC_IT_CADDY_PORT');
        $meeting = $this->runningMeeting();
        $nonce = bin2hex(random_bytes(32));
        $joined = app(RtcJoin::class)->join($meeting->id, $this->patient, 'patient-session', 'audio', hash('sha256', $nonce));
        $generation = $this->generationOf($meeting);
        $origin = 'https://anis.example.test';

        // R13 over real HTTP through Caddy: the code once, from the ANIS origin, with the page's nonce.
        $exchange = fn (string $code, string $proof) => Http::withHeaders(['Host' => 'rtc.example.test', 'Origin' => $origin])
            ->post('http://127.0.0.1:'.$caddy.'/rtc/session', ['join_id' => $joined['join_id'], 'code' => $code, 'proof' => $proof]);
        $wrong = $exchange($joined['exchange']['code'], bin2hex(random_bytes(32)));
        $this->assertSame([404, ''], [$wrong->status(), $wrong->header('Set-Cookie')]);
        $answer = $exchange($joined['exchange']['code'], $nonce);
        $this->assertSame(200, $answer->status());
        preg_match('/__Secure-anis_rtc_adm=([A-Za-z0-9_-]{43})/', (string) $answer->header('Set-Cookie'), $cookie);
        $this->assertNotEmpty($cookie[1] ?? null);
        $this->assertSame(404, $exchange($joined['exchange']['code'], $nonce)->status(), 'An exchange code was accepted twice.');

        $headers = ['Host' => 'rtc.example.test', 'Origin' => $origin, 'Cookie' => '__Secure-anis_rtc_adm='.$cookie[1]];
        // Refused before the media server: no cookie, a foreign origin.
        $this->assertSame(401, $this->signal($caddy, $joined['token'], array_diff_key($headers, ['Cookie' => true]))['status']);
        $this->assertSame(403, $this->signal($caddy, $joined['token'], ['Origin' => 'https://evil.example.test'] + $headers)['status']);
        $this->assertNull($this->participant($generation->mediaRoom(), $generation->beneficiary_identity, 2));

        // Admitted: the connection reaches the room through Caddy, still without media.
        $this->assertSame(101, $this->signal($caddy, $joined['token'], $headers)['status']);
        $participant = $this->participant($generation->mediaRoom(), $generation->beneficiary_identity);
        $this->assertNotNull($participant);
        $this->assertFalse($this->may($participant, 'canPublish'));

        // After a voluntary leave the same token and cookie are refused (R6).
        app(RtcMeetingState::class)->leave($meeting->id, $this->patient, 'patient-session');
        $this->assertSame(403, $this->signal($caddy, $joined['token'], $headers)['status']);

        // The media server's API, the admission check and the webhooks are not reachable through Caddy.
        foreach (['/twirp/livekit.RoomService/ListRooms', '/internal/rtc/admit', '/webhooks/rtc/livekit'] as $path) {
            $this->assertSame(404, Http::withHeaders(['Host' => 'rtc.example.test'])->post('http://127.0.0.1:'.$caddy.$path)->status(), $path);
        }
        $this->assertSame(['exchange_mismatch', 'admission_cookie_missing', 'origin_mismatch', 'revoked'],
            DB::table('rtc_session_events')->where('event', 'admission_refused')->orderBy('id')->pluck('detail')->map(fn ($detail) => json_decode($detail, true)['refusal'])->unique()->values()->all());
    }

    public function test_it05_the_switch_to_the_link_is_verified_by_two_reads_of_the_real_server(): void
    {
        $meeting = $this->runningMeeting();
        $joined = app(RtcJoin::class)->join($meeting->id, $this->guide, 'guide-session', null, hash('sha256', 'nonce'));
        $room = $this->generationOf($meeting)->mediaRoom();
        $this->assertSame(101, $this->signal($this->mediaPort(), $joined['token'])['status']);

        $fallback = app(RtcFallback::class);
        $this->assertSame(['state' => 'ending', 'verified' => false], $fallback->switchToLink($this->admin, $meeting->id, self::REASON, true));
        $this->assertFalse($this->roomListed($room));
        $this->assertTrue($this->closedByServer($this->sockets[0]));
        sleep(RtcEnforcer::SECOND_READ_SECONDS + 1);
        $this->assertSame(['state' => 'ended', 'verified' => true], $fallback->switchToLink($this->admin, $meeting->id, self::REASON, true));
        try {
            app(RtcJoin::class)->join($meeting->id, $this->patient, 'patient-session', null, hash('sha256', 'nonce'));
            $this->fail('A join after the switch was accepted.');
        } catch (RtcRefused $refused) {
            $this->assertSame('switched_to_link', $refused->reason);
        }
    }
}
