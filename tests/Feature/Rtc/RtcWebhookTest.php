<?php

namespace Tests\Feature\Rtc;

use App\Models\Booking;
use App\Models\BookingRtcSession;
use App\Services\Booking\BookingAdmin;
use App\Services\Rtc\LiveKitProvider;
use App\Services\Rtc\RtcEventLog;
use App\Services\Rtc\RtcJoin;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Support\RemovesRowsBlockingRollback;
use Tests\Support\RtcMeetingFixture;
use Tests\TestCase;

/**
 * B9, R8 webhooks (VER-BE-13, VER-BE-14, VER-UN-05 at the route, VER-UN-06). Signed here with the
 * test key pair the way the media server signs them; no real media server sends anything.
 */
class RtcWebhookTest extends TestCase
{
    use DatabaseMigrations;
    use RemovesRowsBlockingRollback;
    use RtcMeetingFixture;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpMeeting();
        $this->withoutDefer();
    }

    protected function tearDown(): void
    {
        $this->removeRowsBlockingRollback();
        parent::tearDown();
    }

    /** A webhook JWT: HS256 with the API secret, iss = API key, sha256 of the raw body. */
    private function signature(string $body, array $claims = [], ?string $secret = null): string
    {
        $encode = fn (array $part) => LiveKitProvider::base64Url(json_encode($part));
        $head = $encode(['alg' => 'HS256', 'typ' => 'JWT']).'.'.$encode($claims + [
            'iss' => 'APItest', 'nbf' => time() - 1, 'exp' => time() + 60, 'sha256' => base64_encode(hash('sha256', $body, true)),
        ]);

        return $head.'.'.LiveKitProvider::base64Url(hash_hmac('sha256', $head, $secret ?? config('anis_rtc.livekit.api_secret'), true));
    }

    /** @param  array<string, mixed>  $event */
    private function send(array $event, ?string $authorization = null, string $address = '127.0.0.1', ?string $forwardedFor = null): TestResponse
    {
        $body = json_encode($event);

        return $this->withServerVariables(['REMOTE_ADDR' => $address])->call('POST', '/webhooks/rtc/livekit', [], [], [], [
            'CONTENT_TYPE' => 'application/webhook+json', 'HTTP_AUTHORIZATION' => $authorization ?? $this->signature($body),
        ] + ($forwardedFor !== null ? ['HTTP_X_FORWARDED_FOR' => $forwardedFor] : []), $body);
    }

    private function event(string $kind, BookingRtcSession $generation, array $participant = [], ?int $createdAt = null): array
    {
        return ['id' => 'EV_'.bin2hex(random_bytes(6)), 'event' => $kind, 'createdAt' => $createdAt ?? now()->getTimestamp(),
            'room' => ['name' => $generation->mediaRoom()], 'participant' => $participant];
    }

    private function liveMeeting(): Booking
    {
        $meeting = $this->meeting();
        $this->at('06:00:05');
        app(RtcJoin::class)->join($meeting->id, $this->guide, 'p', null, hash('sha256', 'nonce'));

        return $meeting;
    }

    public function test_a_verified_event_is_stored_once_against_its_generation(): void
    {
        $meeting = $this->liveMeeting();
        $generation = $this->generationOf($meeting);
        $event = $this->event('participant_left', $generation, ['identity' => $generation->provider_identity, 'sid' => 'PA_one']);

        $this->send($event)->assertOk();
        $this->send($event)->assertOk();

        $stored = DB::table('rtc_session_events')->where('source', 'webhook')->get();
        $this->assertCount(1, $stored);
        $this->assertSame([$generation->id, 'participant_left', 'provider', $event['id']], [$stored[0]->booking_rtc_session_id, $stored[0]->event, $stored[0]->role, $stored[0]->external_id]);
        // Neither the identity nor the connection id is stored.
        $this->assertStringNotContainsString($generation->provider_identity, json_encode($stored));
        $this->assertStringNotContainsString('PA_one', json_encode($stored));
    }

    public function test_an_unverified_webhook_stores_nothing(): void
    {
        $generation = $this->generationOf($this->liveMeeting());
        $event = $this->event('room_finished', $generation);
        $body = json_encode($event);

        $this->send($event, $this->signature($body, secret: str_repeat('x', 48)))->assertUnauthorized();
        $this->send($event, $this->signature($body, ['iss' => 'APIother']))->assertUnauthorized();
        $this->send($event, $this->signature($body, ['exp' => time() - 30]))->assertUnauthorized();
        $this->send($event, $this->signature($body, ['sha256' => base64_encode(hash('sha256', $body.' ', true))]))->assertUnauthorized();
        $this->send($event, '')->assertUnauthorized();
        $this->send(['event' => 'room_finished'])->assertStatus(422);

        $this->assertSame(0, DB::table('rtc_session_events')->where('source', 'webhook')->count());
    }

    public function test_the_route_answers_loopback_only_and_not_while_rtc_is_off(): void
    {
        $generation = $this->generationOf($this->liveMeeting());

        $this->send($this->event('room_started', $generation), address: '10.0.0.8')->assertNotFound();
        // A public request forwarded by a local reverse proxy arrives from loopback too.
        $this->send($this->event('room_started', $generation), forwardedFor: '203.0.113.9, 127.0.0.1')->assertNotFound();
        $this->send($this->event('room_started', $generation), forwardedFor: '127.0.0.1')->assertOk();
        $this->assertSame(1, DB::table('rtc_session_events')->where('source', 'webhook')->count());
        DB::table('rtc_session_events')->where('source', 'webhook')->delete();
        config(['anis_rtc.enabled' => false]);
        $this->send($this->event('room_started', $generation))->assertNotFound();
        $this->assertSame(0, DB::table('rtc_session_events')->where('source', 'webhook')->count());
    }

    public function test_participant_joined_removes_a_connection_that_is_not_an_authorized_join(): void
    {
        $generation = $this->generationOf($this->liveMeeting());
        $this->media->connect($generation->mediaRoom(), $generation->beneficiary_identity, 'PA_copy', str_repeat('a', 43));

        $this->send($this->event('participant_joined', $generation, ['identity' => $generation->beneficiary_identity, 'sid' => 'PA_copy']))->assertOk();

        $this->assertSame([], $this->media->rooms[$generation->mediaRoom()]['participants']);
        $this->assertSame('unknown_join', json_decode(DB::table('rtc_session_events')->where('event', 'participant_removed')->value('detail'), true)['refusal']);
    }

    public function test_room_finished_only_triggers_the_verified_close_of_an_ending_generation(): void
    {
        $meeting = $this->liveMeeting();
        $generation = $this->generationOf($meeting);

        // A live meeting: the event is recorded and changes nothing.
        $this->send($this->event('room_finished', $generation))->assertOk();
        $this->assertSame('live', $this->generationOf($meeting)->status);

        // An ending one: the enforcer's close runs, and ends it only because the room is verified absent.
        $this->at('06:30:00');
        app(BookingAdmin::class)->close($this->admin, $meeting->id, true);
        $this->media->down = true;
        $this->send($this->event('room_finished', $generation))->assertOk();
        $this->assertSame('ending', $this->generationOf($meeting)->status);
        $this->media->down = false;
        $this->send($this->event('room_finished', $generation))->assertOk();
        $this->assertSame('ended', $this->generationOf($meeting)->status);
    }

    public function test_an_event_of_an_earlier_generation_or_from_before_its_generation_has_no_effect(): void
    {
        $meeting = $this->liveMeeting();
        $current = $this->generationOf($meeting);
        $earlier = BookingRtcSession::factory()->ended('rescheduled')->create(['booking_id' => $meeting->id, 'generation' => 7]);
        $this->media->connect($current->mediaRoom(), 'stranger', 'PA_stranger', null);

        // Same identity data, wrong generation: stored against generation 7, current room untouched.
        $this->send($this->event('participant_joined', $earlier, ['identity' => 'stranger', 'sid' => 'PA_stranger']))->assertOk();
        // The current room, but created before the generation existed: stale.
        $this->send($this->event('participant_joined', $current, ['identity' => 'stranger', 'sid' => 'PA_stranger'], $current->created_at->getTimestamp() - 60))->assertOk();
        // A name that is not a meeting room.
        $this->send(['id' => 'EV_other', 'event' => 'track_published', 'room' => ['name' => 'something-else']])->assertOk();

        $this->assertArrayHasKey('stranger', $this->media->rooms[$current->mediaRoom()]['participants']);
        $this->assertSame([[$earlier->id, 'participant_joined'], [$current->id, 'participant_joined'], [null, 'webhook_other']],
            DB::table('rtc_session_events')->where('source', 'webhook')->orderBy('id')->get()->map(fn ($row) => [$row->booking_rtc_session_id, $row->event])->all());
    }

    /** VER-BE-14: webhooks never change a booking or a session result. */
    public function test_webhooks_change_no_booking_and_no_session_result(): void
    {
        $meeting = $this->liveMeeting();
        $generation = $this->generationOf($meeting);
        $before = [DB::table('bookings')->where('id', $meeting->id)->first(), $generation->status];

        foreach (['participant_joined', 'participant_left', 'room_finished'] as $kind) {
            $this->send($this->event($kind, $generation, ['identity' => $generation->provider_identity, 'sid' => 'PA_x']))->assertOk();
        }

        $this->assertEquals($before, [DB::table('bookings')->where('id', $meeting->id)->first(), $this->generationOf($meeting)->status]);
        $this->assertSame(0, DB::table('session_results')->count());
    }

    /** VER-UN-06: unknown keys are dropped, and values that could carry a secret or a person. */
    public function test_the_event_detail_keeps_allow_listed_safe_values_only(): void
    {
        $log = app(RtcEventLog::class);
        $log->record(null, 'app', 'grant_issued', detail: [
            'reason' => 'deadline', 'seq' => 3, 'request_id' => '8f14e45f-ceea-467f-a2b1-6c9a3d3f1e2b', 'name' => 'x', 'url' => 'https://x.test',
            'refusal' => 'someone@example.test',
        ]);
        $log->record(null, 'app', 'grant_issued', detail: ['reason' => 'eyJhbGciOiJIUzI1NiJ9.eyJ.sig', 'refusal' => str_repeat('A', 43), 'status_code' => ['nested']]);

        $this->assertSame([
            ['reason' => 'deadline', 'seq' => 3, 'request_id' => '8f14e45f-ceea-467f-a2b1-6c9a3d3f1e2b'], null,
        ], DB::table('rtc_session_events')->orderBy('id')->pluck('detail')->map(fn ($detail) => $detail === null ? null : json_decode($detail, true))->all());
    }
}
