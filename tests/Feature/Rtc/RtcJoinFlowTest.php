<?php

namespace Tests\Feature\Rtc;

use App\Models\Booking;
use App\Models\BookingRtcSession;
use App\Models\RtcJoinGrant;
use App\Models\User;
use App\Services\Booking\BookingAdmin;
use App\Services\Rtc\DeadlineRecord;
use App\Services\Rtc\RtcActivation;
use App\Services\Rtc\RtcAdmission;
use App\Services\Rtc\RtcEnforcer;
use App\Services\Rtc\RtcGrantSecrets;
use App\Services\Rtc\RtcJoin;
use App\Services\Rtc\RtcRefused;
use Closure;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Support\RemovesRowsBlockingRollback;
use Tests\Support\RtcMeetingFixture;
use Tests\TestCase;

/**
 * Join, admission exchange, activation and pre-admission (B6): VER-BE-01, 03, 04, 05, part of
 * VER-BE-02 and VER-BE-17, and CT-01-C12. The media server is the in-memory fake: these tests
 * prove ANIS's decisions, not the media path, which needs the real server (LB, VER-LNX).
 */
class RtcJoinFlowTest extends TestCase
{
    use DatabaseMigrations;
    use RemovesRowsBlockingRollback;
    use RtcMeetingFixture;

    private const NONCE = 'a1b2c3d4e5f60718293a4b5c6d7e8f90a1b2c3d4e5f60718293a4b5c6d7e8f90';

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpMeeting();
    }

    protected function tearDown(): void
    {
        $this->removeRowsBlockingRollback();
        parent::tearDown();
    }

    /** @return array<string, mixed> */
    private function join(Booking $booking, User $user, string $session = 'session-one', ?string $mode = null, string $nonce = self::NONCE): array
    {
        return app(RtcJoin::class)->join($booking->id, $user, $session, $mode, hash('sha256', $nonce));
    }

    private function refusal(Closure $operation): string
    {
        try {
            $operation();
        } catch (RtcRefused $refused) {
            return $refused->reason;
        }
        $this->fail('Expected a refusal.');
    }

    /** @param  array<string, mixed>  $joined */
    private function exchange(array $joined, string $nonce = self::NONCE, string $origin = 'https://anis.example.test', string $host = 'rtc.example.test'): TestResponse
    {
        return $this->postJson("https://{$host}/rtc/session", ['join_id' => $joined['join_id'], 'code' => $joined['exchange']['code'], 'proof' => $nonce], ['Origin' => $origin]);
    }

    /** @param  array<string, string>  $headers */
    private function admit(?string $cookie, ?string $token, array $headers = [], string $address = '127.0.0.1'): TestResponse
    {
        $this->unencryptedCookies = $cookie === null ? [] : [RtcAdmission::COOKIE => $cookie];

        return $this->withServerVariables(['REMOTE_ADDR' => $address])->get('/internal/rtc/admit', $headers + [
            'X-Forwarded-Host' => 'rtc.example.test', 'Origin' => 'https://anis.example.test', 'Sec-WebSocket-Key' => 'dGVzdA==',
            'X-Forwarded-Uri' => '/rtc?access_token='.$token.'&protocol=16',
        ]);
    }

    /** Join, exchange and connect: what a page does before activation. */
    private function connected(Booking $booking, User $user, string $session = 'session-one', string $sid = 'PA_one'): array
    {
        $joined = $this->join($booking, $user, $session);
        $cookie = $this->exchange($joined)->assertOk()->getCookie(RtcAdmission::COOKIE, false)->getValue();
        $generation = $this->generationOf($booking);
        $this->media->connect($generation->mediaRoom(), app(RtcJoin::class)->identity($generation, $joined['role']), $sid, $joined['join_id']);

        return $joined + ['cookie' => $cookie, 'sid' => $sid];
    }

    // --- VER-BE-01: eligibility ---------------------------------------------------------------

    public function test_only_the_owner_and_the_eligible_assigned_provider_may_join(): void
    {
        $meeting = $this->meeting();
        $this->at('06:00:10');

        $this->assertSame('beneficiary', $this->join($meeting, $this->patient)['role']);
        $this->assertSame('provider', $this->join($meeting, $this->guide)['role']);
        $this->assertSame('not_found', $this->refusal(fn () => $this->join($meeting, $this->admin)));
        $this->assertSame('not_found', $this->refusal(fn () => $this->join($meeting, User::factory()->patient()->create())));
        $this->assertSame('not_found', $this->refusal(fn () => $this->join($meeting, User::factory()->create())));

        // M-1: the provider is no longer eligible for the service, then no longer active.
        DB::table('service_eligibilities')->where('service_provider_id', $this->provider->id)->delete();
        $this->assertSame('ineligible', $this->refusal(fn () => $this->join($meeting, $this->guide)));
        $this->service->providers()->attach($this->provider);
        $this->guide->forceFill(['status' => 'suspended'])->save();
        $this->assertSame('ineligible', $this->refusal(fn () => $this->join($meeting, $this->guide)));
        $this->patient->forceFill(['status' => 'suspended'])->save();
        $this->assertSame('not_found', $this->refusal(fn () => $this->join($meeting, $this->patient)));

        // An unclaimed booking has no beneficiary who can join (O-01); an unassigned one no provider.
        $unclaimed = $this->meeting('08:00', ['user_id' => null, 'assigned_at' => null]);
        $this->at('08:00:10');
        $this->assertSame('not_found', $this->refusal(fn () => $this->join($unclaimed, User::factory()->patient()->create())));
        $this->assertSame('not_found', $this->refusal(fn () => $this->join($unclaimed, User::factory()->create())));
    }

    // --- VER-BE-03: time window, channel, mode -------------------------------------------------

    public function test_join_follows_the_time_window_the_channel_and_the_switch(): void
    {
        $meeting = $this->meeting();
        $this->at('05:59:59');
        $this->assertSame('too_early', $this->refusal(fn () => $this->join($meeting, $this->patient)));
        $this->at('07:00:00');
        $this->assertSame('ended', $this->refusal(fn () => $this->join($meeting, $this->patient)));

        $link = $this->meeting('08:00');
        BookingRtcSession::query()->where('booking_id', $link->id)->delete();
        $switched = $this->meeting('09:00', [], ['status' => 'ended', 'active_booking_id' => null, 'end_reason' => 'switched_to_link', 'end_verified_at' => now(), 'capacity_released_at' => now()]);
        $this->at('09:00:10');
        $this->assertSame('not_found', $this->refusal(fn () => $this->join($link, $this->patient)));
        $this->assertSame('switched_to_link', $this->refusal(fn () => $this->join($switched, $this->patient)));

        // An ending generation refuses; nothing is issued.
        $ending = $this->meeting('10:00', [], ['status' => 'ending', 'end_reason' => 'admin', 'end_claimed_at' => now(), 'room_created_at' => now()]);
        $this->at('10:00:10');
        $this->assertSame('ended', $this->refusal(fn () => $this->join($ending, $this->patient)));

        // The technical switch off: every RTC route answers 404 (VER-BE-02).
        config(['anis_rtc.enabled' => false]);
        $this->actingAs($this->patient)->postJson(route('rtc.join', $ending->id), ['proof' => hash('sha256', self::NONCE)])->assertNotFound()->assertJson(['error' => 'not_found']);
        $this->postJson('https://rtc.example.test/rtc/session', [], ['Origin' => 'https://anis.example.test'])->assertNotFound();
        $this->admit('x', 'y')->assertNotFound();
        $this->assertSame(0, RtcJoinGrant::query()->count());
    }

    /** VER-BE-07 through the join: the first join after a reschedule provisions the next generation and opens its room. */
    public function test_the_first_join_after_a_reschedule_opens_the_next_generation(): void
    {
        $meeting = $this->meeting('06:00', [], ['status' => 'ended', 'active_booking_id' => null, 'end_reason' => 'rescheduled', 'end_verified_at' => now(), 'capacity_released_at' => now()]);
        $this->at('06:00:10');

        $this->assertSame('beneficiary', $this->join($meeting, $this->patient)['role']);

        $generation = $this->generationOf($meeting);
        $this->assertSame([2, 'live', 0, 1], [$generation->generation, $generation->status, $generation->extended_seconds, $generation->deadline_seq]);
        $this->assertSame($generation->effective_ends_at->getTimestamp(), app(DeadlineRecord::class)->stored($generation->mediaRoom())['deadline']);
    }

    public function test_the_mode_is_the_beneficiarys_choice_at_the_first_join_only(): void
    {
        $meeting = $this->meeting();
        $this->at('06:00:10');

        $this->assertSame('video', $this->join($meeting, $this->guide, 'p', 'audio')['mode']);
        $this->assertSame('audio', $this->join($meeting, $this->patient, 'b', 'audio')['mode']);
        $this->assertSame('audio', $this->join($meeting, $this->patient, 'b', 'video')['mode']);
    }

    public function test_join_creates_the_room_with_a_confirmed_deadline_and_issues_a_connect_only_token(): void
    {
        $meeting = $this->meeting();
        $this->at('06:00:10');

        $response = $this->actingAs($this->patient)->postJson(route('rtc.join', $meeting->id), ['proof' => hash('sha256', self::NONCE)]);

        $response->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('ws_url', 'wss://rtc.example.test')->assertJsonPath('exchange.url', 'https://rtc.example.test/rtc/session')
            ->assertJsonPath('role', 'beneficiary')->assertJsonPath('effective_ends_at', '2026-12-06T07:00:00Z');
        $generation = $this->generationOf($meeting);
        // The room name: 32 hex characters and one generation suffix, as the deadline agent reads it.
        $this->assertMatchesRegularExpression('/^[0-9a-f]{32}-g1$/D', $generation->mediaRoom());
        $this->assertSame(['live', 1], [$generation->status, $generation->deadline_seq]);
        $record = app(DeadlineRecord::class)->verify($this->media->rooms[$generation->mediaRoom()]['metadata'], $generation->mediaRoom());
        $this->assertSame(['gen' => 1, 'deadline' => $generation->effective_ends_at->getTimestamp(), 'seq' => 1], array_intersect_key($record, array_flip(['gen', 'deadline', 'seq'])));

        $claims = $this->media->tokenClaims($response->json('token'));
        $this->assertSame([$generation->beneficiary_identity, $generation->mediaRoom(), true, false, false, []], [
            $claims['sub'], $claims['video']['room'], $claims['video']['roomJoin'], $claims['video']['canPublish'], $claims['video']['canSubscribe'], $claims['video']['canPublishSources'],
        ]);
        $this->assertSame($response->json('join_id'), json_decode($claims['metadata'], true)['j']);
        $this->assertSame(43, strlen($response->json('join_id')));
        $this->assertSame(43, strlen($response->json('exchange.code')));

        // A second join keeps the room and the record as they are.
        $this->join($meeting, $this->guide);
        $this->assertSame(1, $this->generationOf($meeting)->deadline_seq);
        $this->assertSame(1, collect($this->media->calls)->filter(fn ($call) => $call === 'CreateRoom')->count());
    }

    public function test_nothing_is_issued_when_the_media_server_does_not_confirm_the_deadline(): void
    {
        $meeting = $this->meeting();
        $this->at('06:00:10');
        $this->media->failMetadata = true;
        $this->assertSame('media_unavailable', $this->refusal(fn () => $this->join($meeting, $this->patient)));
        $this->media->failMetadata = false;
        $this->media->down = true;
        $this->assertSame('media_unavailable', $this->refusal(fn () => $this->join($meeting, $this->patient)));

        $this->assertSame('provisioned', $this->generationOf($meeting)->status);
        $this->assertSame(0, RtcJoinGrant::query()->count());
    }

    public function test_a_repeated_join_supersedes_the_grant_not_yet_activated(): void
    {
        $meeting = $this->meeting();
        $this->at('06:00:10');
        $first = $this->join($meeting, $this->patient);
        $this->join($meeting, $this->patient);

        $this->assertSame('superseded', RtcJoinGrant::query()->where('join_id_hash', RtcGrantSecrets::hash($first['join_id']))->value('revoke_reason'));
        $this->assertSame(1, RtcJoinGrant::query()->whereNull('revoked_at')->count());
        $this->exchange($first)->assertNotFound();
    }

    // --- CT-01: the admission exchange ---------------------------------------------------------

    public function test_the_exchange_sets_a_host_only_cookie_once(): void
    {
        $meeting = $this->meeting();
        $this->at('06:00:10');
        $joined = $this->join($meeting, $this->patient);

        $response = $this->exchange($joined)->assertOk()
            ->assertHeader('Access-Control-Allow-Origin', 'https://anis.example.test')->assertHeader('Access-Control-Allow-Credentials', 'true')
            ->assertHeader('Cache-Control', 'no-store, private');
        $cookie = $response->getCookie(RtcAdmission::COOKIE, false);
        $this->assertSame(['/rtc', null, true, true, 'strict'], [$cookie->getPath(), $cookie->getDomain(), $cookie->isSecure(), $cookie->isHttpOnly(), $cookie->getSameSite()]);
        $this->assertTrue(RtcGrantSecrets::isRandom($cookie->getValue()));
        // Until the effective end plus the longest extension, never longer.
        $this->assertSame(now()->getTimestamp() + 3590 + 900, $cookie->getExpiresTime());
        $this->assertSame(RtcGrantSecrets::hash($cookie->getValue()), RtcJoinGrant::query()->sole()->admission_hash);
        // The signalling host never starts a session: the admission cookie is the only cookie.
        $this->assertSame([RtcAdmission::COOKIE], array_map(fn ($cookie) => $cookie->getName(), $response->headers->getCookies()));

        // C-02, C-03: used once.
        $this->exchange($joined)->assertNotFound();
        $this->assertSame(RtcGrantSecrets::hash($cookie->getValue()), RtcJoinGrant::query()->sole()->admission_hash);
    }

    public function test_the_exchange_answers_the_anis_origin_on_the_signalling_host_only(): void
    {
        $meeting = $this->meeting();
        $this->at('06:00:10');
        $joined = $this->join($meeting, $this->patient);

        foreach (['https://evil.example.test', 'http://anis.example.test', 'https://anis.example.test.evil.test', 'null'] as $origin) {
            $this->exchange($joined, origin: $origin)->assertForbidden()->assertHeaderMissing('Access-Control-Allow-Origin');
        }
        $this->postJson('https://rtc.example.test/rtc/session', ['join_id' => $joined['join_id'], 'code' => $joined['exchange']['code'], 'proof' => self::NONCE])->assertForbidden();
        $this->exchange($joined, host: 'anis.example.test')->assertNotFound();
        $this->call('OPTIONS', 'https://rtc.example.test/rtc/session', server: ['HTTP_ORIGIN' => 'https://evil.example.test'])->assertForbidden()->assertHeaderMissing('Access-Control-Allow-Origin');
        $this->call('OPTIONS', 'https://rtc.example.test/rtc/session', server: ['HTTP_ORIGIN' => 'https://anis.example.test'])->assertNoContent()
            ->assertHeader('Access-Control-Allow-Origin', 'https://anis.example.test')->assertHeader('Access-Control-Allow-Methods', 'POST');
        // C-07: POST only, and the code in a URL is never read.
        $this->get('https://rtc.example.test/rtc/session?code='.$joined['exchange']['code'])->assertMethodNotAllowed();
        $this->postJson('https://rtc.example.test/rtc/session?join_id='.$joined['join_id'].'&code='.$joined['exchange']['code'].'&proof='.self::NONCE, [], ['Origin' => 'https://anis.example.test'])->assertStatus(422);
        // In place of CSRF: a form post, which a browser sends cross-site without a preflight, is refused
        // even from the right origin; only a JSON body (preflighted) is read.
        foreach (['application/x-www-form-urlencoded', 'text/plain', 'multipart/form-data; boundary=x'] as $type) {
            $this->call('POST', 'https://rtc.example.test/rtc/session', ['join_id' => $joined['join_id'], 'code' => $joined['exchange']['code'], 'proof' => self::NONCE], [], [], [
                'HTTP_ORIGIN' => 'https://anis.example.test', 'CONTENT_TYPE' => $type,
            ])->assertForbidden();
        }

        // None of these consumed the code.
        $this->exchange($joined)->assertOk();
    }

    public function test_the_exchange_proves_the_binding_and_expires_after_thirty_seconds(): void
    {
        $meeting = $this->meeting();
        $this->at('06:00:10');
        $joined = $this->join($meeting, $this->patient);
        $other = $this->join($meeting, $this->guide);

        // C-04: another proof, another grant's code, another browser session.
        $this->exchange($joined, str_repeat('0', 64))->assertNotFound();
        $this->exchange(['join_id' => $joined['join_id'], 'exchange' => ['code' => $other['exchange']['code']]])->assertNotFound();
        $grant = RtcJoinGrant::query()->where('join_id_hash', RtcGrantSecrets::hash($joined['join_id']))->sole();
        $stored = $grant->browser_session_hash;
        $grant->forceFill(['browser_session_hash' => RtcGrantSecrets::sessionHash('another-browser')])->save();
        $this->exchange($joined)->assertNotFound();
        $grant->forceFill(['browser_session_hash' => $stored])->save();

        // C-02: at most 30 seconds.
        $this->travel(31)->seconds();
        $this->exchange($joined)->assertStatus(410)->assertJson(['error' => 'expired']);
        $this->assertSame(3, DB::table('rtc_session_events')->where('event', 'admission_refused')->where('detail->refusal', 'exchange_mismatch')->count());
    }

    public function test_a_change_of_eligibility_between_join_and_exchange_refuses_the_exchange(): void
    {
        $meeting = $this->meeting();
        $this->at('06:00:10');
        $provider = $this->join($meeting, $this->guide);
        DB::table('service_eligibilities')->where('service_provider_id', $this->provider->id)->delete();
        $this->exchange($provider)->assertNotFound();

        $patient = $this->join($meeting, $this->patient);
        $this->patient->forceFill(['status' => 'suspended'])->save();
        $this->exchange($patient)->assertNotFound();
        $this->patient->forceFill(['status' => 'active'])->save();

        // C-10: closing the booking revokes every grant; the code dies with it.
        $patient = $this->join($meeting, $this->patient);
        app(BookingAdmin::class)->close($this->admin, $meeting->id, true);
        $this->exchange($patient)->assertNotFound();
        $this->assertSame(['ineligible', 'ineligible', 'revoked'], DB::table('rtc_session_events')->where('event', 'admission_refused')->orderBy('id')->pluck('detail')->map(fn ($detail) => json_decode($detail, true)['refusal'])->all());
    }

    /**
     * One column, two states kept apart: before the exchange admission_hash holds a keyed exchange
     * hash that no cookie can match; after it, the cookie's hash that no exchange can match.
     */
    public function test_the_exchange_state_and_the_admission_state_never_stand_for_each_other(): void
    {
        $meeting = $this->meeting();
        $this->at('06:00:10');
        $joined = $this->join($meeting, $this->patient);
        $generation = $this->generationOf($meeting);
        $this->media->connect($generation->mediaRoom(), $generation->beneficiary_identity, 'PA_one', $joined['join_id']);

        // Before the exchange: neither the code, the join id nor the nonce admits.
        foreach ([$joined['exchange']['code'], $joined['join_id'], self::NONCE] as $value) {
            $this->admit($value, $joined['token'])->assertUnauthorized();
        }

        $cookie = $this->exchange($joined)->assertOk()->getCookie(RtcAdmission::COOKIE, false)->getValue();

        // After it: the cookie is not an exchange code, and the spent code is not a cookie.
        $this->exchange(['join_id' => $joined['join_id'], 'exchange' => ['code' => $cookie]])->assertNotFound();
        $this->admit($joined['exchange']['code'], $joined['token'])->assertUnauthorized();
        $this->admit($cookie, $joined['token'])->assertOk();
    }

    // --- VER-BE-04: activation -----------------------------------------------------------------

    public function test_activation_grants_media_to_the_one_connection_of_the_same_browser(): void
    {
        $meeting = $this->meeting();
        $this->at('06:00:10');
        $joined = $this->connected($meeting, $this->patient);
        $activation = app(RtcActivation::class);

        $this->assertSame('not_found', $this->refusal(fn () => $activation->activate($joined['join_id'], $this->patient, 'another-browser', 'PA_one')));
        $this->assertSame('not_found', $this->refusal(fn () => $activation->activate($joined['join_id'], $this->guide, 'session-one', 'PA_one')));
        $this->assertSame('not_connected', $this->refusal(fn () => $activation->activate($joined['join_id'], $this->patient, 'session-one', 'PA_other')));

        $result = $activation->activate($joined['join_id'], $this->patient, 'session-one', 'PA_one');
        $this->assertSame(['publish' => ['camera', 'microphone'], 'subscribe' => true], $result['permissions']);
        $generation = $this->generationOf($meeting);
        $granted = $this->media->rooms[$generation->mediaRoom()]['participants'][$generation->beneficiary_identity]['permission'];
        $this->assertSame(['can_subscribe' => true, 'can_publish' => true, 'sources' => ['MICROPHONE', 'CAMERA']], $granted);
        $this->assertSame($generation->id.':beneficiary', RtcJoinGrant::query()->whereNotNull('activated_at')->sole()->live_key);
        // Idempotent for the same connection.
        $this->assertSame($result['permissions'], $activation->activate($joined['join_id'], $this->patient, 'session-one', 'PA_one')['permissions']);
    }

    public function test_activation_refuses_a_connection_with_another_join_reference_or_after_the_connect_window(): void
    {
        $meeting = $this->meeting();
        $this->at('06:00:10');
        $first = $this->join($meeting, $this->patient, 'session-one', 'audio');
        $generation = $this->generationOf($meeting);
        // A copied token of an older join connects under the role's identity.
        $this->media->connect($generation->mediaRoom(), $generation->beneficiary_identity, 'PA_copy', RtcGrantSecrets::random());
        $this->assertSame('identity_mismatch', $this->refusal(fn () => app(RtcActivation::class)->activate($first['join_id'], $this->patient, 'session-one', 'PA_copy')));

        $this->media->connect($generation->mediaRoom(), $generation->beneficiary_identity, 'PA_late', $first['join_id']);
        $this->travel(61)->seconds();
        $this->assertSame('expired', $this->refusal(fn () => app(RtcActivation::class)->activate($first['join_id'], $this->patient, 'session-one', 'PA_late')));
        $this->assertNull($this->media->rooms[$generation->mediaRoom()]['participants'][$generation->beneficiary_identity]['permission']);
    }

    public function test_a_newer_activation_of_the_same_role_replaces_the_older_connection(): void
    {
        $meeting = $this->meeting();
        $this->at('06:00:10');
        $first = $this->connected($meeting, $this->patient, 'session-one', 'PA_one');
        app(RtcActivation::class)->activate($first['join_id'], $this->patient, 'session-one', 'PA_one');
        $second = $this->connected($meeting, $this->patient, 'session-two', 'PA_two');
        app(RtcActivation::class)->activate($second['join_id'], $this->patient, 'session-two', 'PA_two');

        $this->assertSame('replaced', RtcJoinGrant::query()->where('join_id_hash', RtcGrantSecrets::hash($first['join_id']))->value('revoke_reason'));
        $this->assertSame(1, RtcJoinGrant::query()->whereNotNull('live_key')->count());
        $this->assertSame('PA_two', RtcJoinGrant::query()->whereNotNull('live_key')->value('participant_sid'));
    }

    public function test_activation_over_http_answers_the_contract(): void
    {
        $meeting = $this->meeting();
        $this->at('06:00:10');
        $this->actingAs($this->patient)->postJson(route('rtc.activate', RtcGrantSecrets::random()), ['participant_sid' => 'PA_one'])
            ->assertNotFound()->assertJson(['error' => 'not_found'])->assertJsonStructure(['message', 'server_time']);
        $this->actingAs($this->patient)->postJson(route('rtc.activate', RtcGrantSecrets::random()), ['participant_sid' => 'bad sid'])->assertStatus(422);
        $this->post('/rtc/grants/short/activate')->assertNotFound();
    }

    // --- VER-BE-05: pre-admission --------------------------------------------------------------

    public function test_admission_needs_the_cookie_the_token_and_the_origin_together(): void
    {
        $meeting = $this->meeting();
        $this->at('06:00:10');
        $joined = $this->connected($meeting, $this->patient);
        $other = $this->connected($meeting, $this->guide, 'session-g', 'PA_g');

        $this->admit($joined['cookie'], $joined['token'])->assertOk()->assertContent('');
        $this->admit($joined['cookie'], $joined['token'], address: '10.0.0.8')->assertNotFound();
        // A copied token without the cookie, or with another grant's cookie (SPK pattern).
        $this->admit(null, $joined['token'])->assertUnauthorized();
        $this->admit($other['cookie'], $joined['token'])->assertForbidden();
        $this->admit($joined['cookie'], null)->assertUnauthorized();
        $this->admit($joined['cookie'], $joined['token'].'x')->assertUnauthorized();
        $this->admit($joined['cookie'], $joined['token'], ['Origin' => 'https://evil.example.test'])->assertForbidden();
        $this->admit($joined['cookie'], $joined['token'], ['X-Forwarded-Host' => 'anis.example.test'])->assertForbidden();
        $this->admit(RtcGrantSecrets::random(), $joined['token'])->assertUnauthorized();

        // Revoked by a booking change, then ended: refused.
        app(BookingAdmin::class)->close($this->admin, $meeting->id, true);
        $this->admit($joined['cookie'], $joined['token'])->assertForbidden();
        $codes = DB::table('rtc_session_events')->where('event', 'admission_refused')->pluck('detail')->map(fn ($detail) => json_decode($detail, true)['refusal'])->all();
        $this->assertSame(['admission_cookie_missing', 'identity_mismatch', 'token_missing', 'token_invalid', 'origin_mismatch', 'host_mismatch', 'admission_unknown', 'revoked'], $codes);
    }

    // --- R7-A1 (RTC07-F1-OBS-01): the substitute token --------------------------------------------

    /**
     * A token as the media server refreshes it after R4: same identity, room and join reference,
     * with the media permissions of the activated connection.
     *
     * @param  array<string, mixed>  $video
     */
    private function refreshedToken(string $room, string $identity, string $joinId, array $video): string
    {
        $part = fn (array $value): string => rtrim(strtr(base64_encode((string) json_encode($value)), '+/', '-_'), '=');
        $claims = ['iss' => config('anis_rtc.livekit.api_key'), 'sub' => $identity, 'nbf' => time() - 5, 'exp' => time() + 600, 'jti' => 'refresh',
            'metadata' => json_encode(['j' => $joinId]), 'video' => ['room' => $room, 'roomJoin' => true] + $video];
        $signed = $part(['alg' => 'HS256', 'typ' => 'JWT']).'.'.$part($claims);

        return $signed.'.'.rtrim(strtr(base64_encode(hash_hmac('sha256', $signed, (string) config('anis_rtc.livekit.api_secret'), true)), '+/', '-_'), '=');
    }

    /** @return array<string, mixed> */
    private function substituteClaims(TestResponse $response): array
    {
        $token = $response->headers->get(RtcAdmission::TOKEN_HEADER);
        $this->assertIsString($token);
        $claims = $this->media->tokenClaims($token);
        $this->assertIsArray($claims, 'The substitute token is signed with the media server key.');

        return $claims;
    }

    public function test_admission_answers_with_a_connect_only_substitute_for_the_admitted_grant(): void
    {
        $meeting = $this->meeting();
        $this->at('06:00:10');
        $joined = $this->connected($meeting, $this->patient);
        $generation = $this->generationOf($meeting);

        $response = $this->admit($joined['cookie'], $joined['token'])->assertOk()->assertContent('');
        $claims = $this->substituteClaims($response);
        $this->assertNotSame($joined['token'], $response->headers->get(RtcAdmission::TOKEN_HEADER));
        $this->assertSame($generation->beneficiary_identity, $claims['sub']);
        $this->assertSame(['j' => $joined['join_id']], json_decode($claims['metadata'], true));
        $this->assertSame(['room' => $generation->mediaRoom(), 'roomJoin' => true, 'canPublish' => false, 'canSubscribe' => false, 'canPublishData' => false, 'canPublishSources' => []], $claims['video']);
        $this->assertLessThanOrEqual((int) config('anis_rtc.connect_seconds'), $claims['exp'] - time());
        $this->assertGreaterThan(0, $claims['exp'] - time());
    }

    public function test_a_refreshed_token_with_media_permissions_reaches_the_media_server_only_as_connect_only(): void
    {
        $meeting = $this->meeting();
        $this->at('06:00:10');
        $joined = $this->connected($meeting, $this->patient);
        app(RtcActivation::class)->activate($joined['join_id'], $this->patient, 'session-one', 'PA_one');
        $generation = $this->generationOf($meeting);
        $refreshed = $this->refreshedToken($generation->mediaRoom(), $generation->beneficiary_identity, $joined['join_id'],
            ['canPublish' => true, 'canSubscribe' => true, 'canPublishData' => false, 'canPublishSources' => ['MICROPHONE', 'CAMERA']]);

        // A full reconnection after R4, past the connect window: admitted, but without media.
        $this->travel(5)->minutes();
        $claims = $this->substituteClaims($this->admit($joined['cookie'], $refreshed)->assertOk());
        $this->assertFalse($claims['video']['canPublish']);
        $this->assertFalse($claims['video']['canSubscribe']);
        $this->assertFalse($claims['video']['canPublishData']);
        $this->assertSame([], $claims['video']['canPublishSources']);
        // Carried in the Authorization header instead of the query: the same answer.
        $this->assertFalse($this->substituteClaims($this->admit($joined['cookie'], '', ['Authorization' => 'Bearer '.$refreshed]))['video']['canPublish']);
    }

    public function test_no_refusal_carries_a_substitute_token(): void
    {
        $meeting = $this->meeting();
        $this->at('06:00:10');
        $joined = $this->connected($meeting, $this->patient);
        $generation = $this->generationOf($meeting);
        $admin = $this->refreshedToken($generation->mediaRoom(), $generation->beneficiary_identity, $joined['join_id'], ['roomAdmin' => true]);

        foreach ([
            $this->admit(null, $joined['token']),
            $this->admit($joined['cookie'], null),
            $this->admit($joined['cookie'], $joined['token'].'x'),
            $this->admit($joined['cookie'], $admin),
            $this->admit($joined['cookie'], $joined['token'], ['Origin' => 'https://evil.example.test']),
            $this->admit($joined['cookie'], $joined['token'], address: '10.0.0.8'),
        ] as $refused) {
            $this->assertNotSame(200, $refused->getStatusCode());
            $this->assertFalse($refused->headers->has(RtcAdmission::TOKEN_HEADER));
        }
        // A token-header value the client sent is never read by R7.
        $this->admit(null, null, [RtcAdmission::TOKEN_HEADER => $joined['token']])->assertUnauthorized()->assertHeaderMissing(RtcAdmission::TOKEN_HEADER);
    }

    /** CT-01-C04-A1 (b): once the sweep revokes an unactivated grant, R7 refuses it; a new join works. */
    public function test_admission_refuses_a_grant_revoked_as_not_activated_and_a_new_join_succeeds(): void
    {
        $meeting = $this->meeting();
        $this->at('06:00:10');
        $joined = $this->connected($meeting, $this->patient);
        $this->admit($joined['cookie'], $joined['token'])->assertOk();

        // No R4 before the connect window closes: removed and revoked.
        $this->travel(61)->seconds();
        $this->assertSame(1, app(RtcEnforcer::class)->run()['removed']);
        $this->admit($joined['cookie'], $joined['token'])->assertForbidden()->assertHeaderMissing(RtcAdmission::TOKEN_HEADER);
        $this->assertSame('revoked', json_decode((string) DB::table('rtc_session_events')->where('event', 'admission_refused')->orderByDesc('id')->value('detail'), true)['refusal']);
        $this->assertSame('not_found', $this->refusal(fn () => app(RtcActivation::class)->activate($joined['join_id'], $this->patient, 'session-one', 'PA_one')));

        // The same browser joins again.
        $again = $this->connected($meeting, $this->patient, 'session-one', 'PA_two');
        $this->admit($again['cookie'], $again['token'])->assertOk()->assertHeader(RtcAdmission::TOKEN_HEADER);
        $this->assertSame(['publish' => ['camera', 'microphone'], 'subscribe' => true], app(RtcActivation::class)->activate($again['join_id'], $this->patient, 'session-one', 'PA_two')['permissions']);
    }

    // --- VER-BE-17 (part): nothing secret is stored ---------------------------------------------

    public function test_no_raw_join_id_code_cookie_or_token_is_stored(): void
    {
        $meeting = $this->meeting();
        $this->at('06:00:10');
        $joined = $this->connected($meeting, $this->patient);
        app(RtcActivation::class)->activate($joined['join_id'], $this->patient, 'session-one', 'PA_one');
        $this->admit($joined['cookie'], $joined['token'])->assertOk();

        $stored = json_encode([DB::table('rtc_join_grants')->get(), DB::table('rtc_session_events')->get(), DB::table('booking_rtc_sessions')->get()]);
        foreach ([$joined['join_id'], $joined['exchange']['code'], $joined['cookie'], $joined['token'], 'session-one', self::NONCE] as $secret) {
            $this->assertStringNotContainsString($secret, $stored);
        }
    }
}
