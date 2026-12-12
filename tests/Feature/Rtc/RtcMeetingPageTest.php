<?php

namespace Tests\Feature\Rtc;

use App\Services\Rtc\RtcJoin;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Vite;
use Tests\Support\RemovesRowsBlockingRollback;
use Tests\Support\RtcMeetingFixture;
use Tests\TestCase;

/**
 * RTC-07 F1, the meeting page (R1): its own Content-Security-Policy and permissions, relative
 * endpoint addresses for the page's script, and nothing secret in the HTML. The call itself is
 * proven in a real browser (VER-BR), not here.
 */
class RtcMeetingPageTest extends TestCase
{
    use DatabaseMigrations;
    use RemovesRowsBlockingRollback;
    use RtcMeetingFixture;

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

    public function test_the_page_runs_under_its_own_content_security_policy(): void
    {
        $meeting = $this->meeting();
        $this->at('05:55:00');

        $page = $this->actingAs($this->patient)->get(route('rtc.meeting', $meeting->id))->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')->assertHeader('Referrer-Policy', 'no-referrer')
            ->assertHeader('Permissions-Policy', 'camera=(self), microphone=(self), display-capture=(), geolocation=()')
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        $policy = (string) $page->headers->get('Content-Security-Policy');
        $nonce = Vite::cspNonce();
        $this->assertIsString($nonce);
        $this->assertGreaterThanOrEqual(40, strlen($nonce));
        $this->assertStringContainsString("script-src 'self' 'nonce-{$nonce}'", $policy);
        $this->assertStringContainsString("connect-src 'self' https://rtc.example.test wss://rtc.example.test", $policy);
        foreach (["default-src 'self'", "object-src 'none'", "base-uri 'none'", "frame-ancestors 'none'", "form-action 'self'"] as $directive) {
            $this->assertStringContainsString($directive, $policy);
        }
        foreach (['unsafe-inline', 'unsafe-eval', '*', 'http:'] as $weakness) {
            $this->assertStringNotContainsString($weakness, $policy);
        }
    }

    public function test_each_response_gets_a_new_nonce(): void
    {
        $meeting = $this->meeting();
        $this->at('05:55:00');

        $first = $this->actingAs($this->patient)->get(route('rtc.meeting', $meeting->id))->headers->get('Content-Security-Policy');
        $second = $this->actingAs($this->patient)->get(route('rtc.meeting', $meeting->id))->headers->get('Content-Security-Policy');

        $this->assertNotSame($first, $second);
    }

    public function test_the_page_gives_its_script_relative_endpoints_and_no_secret(): void
    {
        $meeting = $this->meeting();
        $this->at('06:00:05');
        $joined = app(RtcJoin::class)->join($meeting->id, $this->patient, 'b', 'video', hash('sha256', 'nonce'));
        $generation = $this->generationOf($meeting);

        $html = $this->actingAs($this->patient)->get(route('rtc.meeting', $meeting->id))->assertOk()
            ->assertSee('data-rtc-meeting', false)
            ->assertSee('data-role="beneficiary"', false)
            ->assertSee('data-state-url="/rtc/bookings/'.$meeting->id.'/state"', false)
            ->assertSee('data-join-url="/rtc/bookings/'.$meeting->id.'/join"', false)
            ->assertSee('data-leave-url="/rtc/bookings/'.$meeting->id.'/leave"', false)
            ->assertSee('data-activate-url="/rtc/grants/__JOIN__/activate"', false)
            ->assertSee('name="mode"', false)
            ->getContent();

        foreach ([$generation->room_name, $generation->provider_identity, $generation->beneficiary_identity, $joined['join_id'], $joined['exchange']['code'], 'eyJ', 'ws_url', 'wss://'] as $secret) {
            $this->assertStringNotContainsString($secret, $html);
        }
        $this->assertStringNotContainsString('style="', $html, 'An inline style attribute would need unsafe-inline.');
        $this->assertDoesNotMatchRegularExpression('/<script(?![^>]*\bsrc=)/i', $html, 'An inline script would need unsafe-inline.');
    }

    /**
     * RTC-07 F2: the device check and the in-call device switch are on the page, the headers that
     * govern the camera and microphone are unchanged, and nothing starts a device by itself.
     */
    public function test_the_page_offers_the_device_check_and_the_in_call_switch(): void
    {
        $meeting = $this->meeting();
        $this->at('05:55:00');

        foreach ([$this->patient, $this->guide] as $participant) {
            $page = $this->actingAs($participant)->get(route('rtc.meeting', $meeting->id))->assertOk()
                ->assertHeader('Permissions-Policy', 'camera=(self), microphone=(self), display-capture=(), geolocation=()')
                ->assertSee('data-preview-start', false)
                ->assertSee('data-permission-help', false)
                ->assertSee('data-device-check hidden', false)
                ->assertSee('data-picker="videoinput"', false)
                ->assertSee('data-picker="audioinput"', false)
                ->assertSee('data-picker="audiooutput"', false)
                ->assertSee('data-level', false)
                ->assertSee('data-speaker-note hidden', false)
                ->assertSee('data-test-tone', false)
                ->assertSee('data-devices aria-haspopup="dialog"', false)
                ->assertSee('data-devices-dialog', false)
                ->assertSee('data-call-picker="audiooutput"', false);

            $html = (string) $page->getContent();
            $this->assertStringContainsString("media-src 'self' blob: mediastream:", (string) $page->headers->get('Content-Security-Policy'));
            $this->assertStringNotContainsString('style="', $html, 'An inline style attribute would need unsafe-inline.');
            $this->assertDoesNotMatchRegularExpression('/<video[^>]*data-preview[^>]*\ssrc=/i', $html, 'The preview has no source until the user starts the check.');
        }
    }

    /**
     * RTC-07 F3: the countdown for both parties, the extension (R5 address, button and dialog) for
     * the provider only, and the notice for the beneficiary only. Headers are unchanged.
     */
    public function test_the_page_offers_the_countdown_and_the_extension_by_role(): void
    {
        $meeting = $this->meeting();
        $this->at('05:55:00');
        $extendUrl = 'data-extend-url="/rtc/bookings/'.$meeting->id.'/extend"';

        $guide = $this->actingAs($this->guide)->get(route('rtc.meeting', $meeting->id))->assertOk()
            ->assertHeader('Permissions-Policy', 'camera=(self), microphone=(self), display-capture=(), geolocation=()')
            ->assertSee($extendUrl, false)
            ->assertSee('data-extend aria-haspopup="dialog" hidden', false)
            ->assertSee('data-extend-dialog', false)
            ->assertSee('name="extend-minutes" value="5"', false)
            ->assertSee('name="extend-minutes" value="10"', false)
            ->assertSee('name="extend-minutes" value="15"', false)
            ->assertDontSee('data-extension-banner', false);
        $patient = $this->actingAs($this->patient)->get(route('rtc.meeting', $meeting->id))->assertOk()
            ->assertDontSee('data-extend', false)
            ->assertSee('data-extension-banner hidden', false);

        foreach ([$guide, $patient] as $page) {
            $page->assertSee('data-countdown data-stage="normal"', false)
                ->assertSee('data-announce', false)
                ->assertSee('data-time-zone="'.config('anis_booking.business_timezone').'"', false);
            $policy = (string) $page->headers->get('Content-Security-Policy');
            $this->assertStringContainsString("connect-src 'self' https://rtc.example.test wss://rtc.example.test", $policy);
            $this->assertStringNotContainsString('unsafe-inline', $policy);
            $this->assertStringNotContainsString('style="', (string) $page->getContent(), 'An inline style attribute would need unsafe-inline.');
        }
    }

    public function test_the_provider_gets_no_mode_choice(): void
    {
        $meeting = $this->meeting();
        $this->at('05:55:00');

        $this->actingAs($this->guide)->get(route('rtc.meeting', $meeting->id))->assertOk()
            ->assertSee('data-role="provider"', false)
            ->assertDontSee('name="mode"', false);
    }

    public function test_the_page_stays_hidden_from_others_and_while_rtc_is_off(): void
    {
        $meeting = $this->meeting();
        $this->at('05:55:00');

        $this->actingAs($this->admin)->get(route('rtc.meeting', $meeting->id))->assertNotFound();
        config(['anis_rtc.enabled' => false]);
        $this->actingAs($this->patient)->get(route('rtc.meeting', $meeting->id))->assertNotFound()
            ->assertHeaderMissing('Permissions-Policy');
    }
}
