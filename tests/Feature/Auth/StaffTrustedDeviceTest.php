<?php

namespace Tests\Feature\Auth;

use App\Models\OneTimeCode;
use App\Models\SecurityEvent;
use App\Models\TrustedDevice;
use App\Models\User;
use App\Notifications\TwoFactorCodeMail;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * A staff device trusted for 30 days (DEC-AUTH-004, PND-AUTH-03 to 06), the same answer
 * for an unknown email and a wrong password (REQ-AUTH-25, REQ-AUTH-26), and cutting
 * every way in at once (sign out everywhere, suspension, password reset).
 */
class StaffTrustedDeviceTest extends TestCase
{
    use LazilyRefreshDatabase;

    private const COOKIE = 'anis_trusted_device';

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
    }

    public function test_a_trusted_device_spares_the_code_but_never_the_password(): void
    {
        $guide = User::factory()->create();
        $token = $this->trustThisDevice($guide);

        $this->assertSame(1, TrustedDevice::where('user_id', $guide->id)->count());
        $this->assertSame(64, strlen(TrustedDevice::sole()->token_hash));
        $this->assertNotSame($token, TrustedDevice::sole()->token_hash, 'Only the hash is stored.');

        $this->withCookie(self::COOKIE, $token)
            ->post(route('staff.login'), ['email' => $guide->email, 'password' => 'password'])
            ->assertRedirect(route('staff.dashboard'));
        $this->assertAuthenticatedAs($guide);
        Notification::assertSentToTimes($guide, TwoFactorCodeMail::class, 1);

        $this->post(route('logout'));
        $this->withCookie(self::COOKIE, $token)
            ->from(route('staff.login'))
            ->post(route('staff.login'), ['email' => $guide->email, 'password' => 'wrong-password'])
            ->assertSessionHasErrors('credentials');
        $this->assertGuest();
    }

    public function test_the_trust_ends_after_30_days_and_is_never_renewed_by_use(): void
    {
        $guide = User::factory()->create();
        $token = $this->trustThisDevice($guide);
        $expiresAt = TrustedDevice::sole()->expires_at;

        $this->assertEqualsWithDelta(now()->addDays(30)->timestamp, $expiresAt->timestamp, 5);

        $this->travel(29)->days();
        $this->withCookie(self::COOKIE, $token)->post(route('staff.login'), ['email' => $guide->email, 'password' => 'password'])
            ->assertRedirect(route('staff.dashboard'));
        $this->post(route('logout'));
        $this->assertEquals($expiresAt, TrustedDevice::sole()->expires_at);

        $this->travel(2)->days();
        $this->withCookie(self::COOKIE, $token)->post(route('staff.login'), ['email' => $guide->email, 'password' => 'password'])
            ->assertRedirect(route('staff.verify'));
        $this->assertGuest();
    }

    public function test_no_trust_without_the_explicit_choice_and_none_for_another_account(): void
    {
        $guide = User::factory()->create();
        $other = User::factory()->create();

        $this->post(route('staff.login'), ['email' => $guide->email, 'password' => 'password']);
        $this->post(route('staff.verify'), ['code' => $this->sentCode($guide)])->assertCookieMissing(self::COOKIE);
        $this->assertSame(0, TrustedDevice::count());
        $this->post(route('logout'));

        $this->travel(61)->seconds();
        $token = $this->trustThisDevice($guide);
        $this->withCookie(self::COOKIE, $token)->post(route('staff.login'), ['email' => $other->email, 'password' => 'password'])
            ->assertRedirect(route('staff.verify'));
    }

    public function test_unknown_email_and_wrong_password_get_the_same_answer(): void
    {
        $guide = User::factory()->create();

        $answer = ['credentials' => 'البريد أو كلمة المرور غير صحيحة.'];

        $unknown = $this->from(route('staff.login'))->post(route('staff.login'), ['email' => 'nobody@example.com', 'password' => 'password'])
            ->assertRedirect(route('staff.login'))->assertSessionHasErrors($answer);
        $wrong = $this->from(route('staff.login'))->post(route('staff.login'), ['email' => $guide->email, 'password' => 'not-it'])
            ->assertRedirect(route('staff.login'))->assertSessionHasErrors($answer);

        $this->assertSame($unknown->getStatusCode(), $wrong->getStatusCode());
        $this->assertSame(2, SecurityEvent::where('type', 'staff.password_failed')->count());
    }

    public function test_signing_out_everywhere_cuts_sessions_codes_and_trusted_devices(): void
    {
        config(['session.driver' => 'database']);
        $guide = User::factory()->create();
        $this->trustThisDevice($guide);
        DB::table('sessions')->insert(['id' => 'other-device', 'user_id' => $guide->id, 'payload' => '', 'last_activity' => now()->timestamp]);
        $openCode = OneTimeCode::factory()->for($guide)->create();
        $rememberToken = $guide->fresh()->remember_token;

        $this->actingAs($guide)->post(route('logout.everywhere'))->assertRedirect(route('staff.login'));

        $this->assertGuest();
        $this->assertSame(0, DB::table('sessions')->where('user_id', $guide->id)->count());
        $this->assertSame(0, TrustedDevice::count());
        $this->assertNotNull($openCode->fresh()->invalidated_at);
        $this->assertNotSame($rememberToken, $guide->fresh()->remember_token);
        $this->assertSame(1, SecurityEvent::where('type', 'access.revoked')->count());
    }

    public function test_suspending_a_member_cuts_their_trusted_devices(): void
    {
        $admin = User::factory()->admin()->create();
        $guide = User::factory()->create();
        $this->trustThisDevice($guide);
        $this->post(route('logout'));

        $this->actingAs($admin)->patch(route('staff.team.status', $guide), ['status' => 'suspended']);

        $this->assertSame(0, TrustedDevice::where('user_id', $guide->id)->count());
    }

    /**
     * Sign in fully with "trust this device" ticked; returns the cookie's token.
     */
    private function trustThisDevice(User $user): string
    {
        $this->post(route('staff.login'), ['email' => $user->email, 'password' => 'password', 'trust_device' => '1'])
            ->assertRedirect(route('staff.verify'));

        $response = $this->post(route('staff.verify'), ['code' => $this->sentCode($user)])->assertRedirect(route('staff.dashboard'));
        $token = $response->getCookie(self::COOKIE)?->getValue();
        $this->assertIsString($token);

        $this->post(route('logout'));

        return $token;
    }

    private function sentCode(User $user): string
    {
        return Notification::sent($user, TwoFactorCodeMail::class)->last()->code;
    }
}
