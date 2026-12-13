<?php

namespace Tests\Feature\Auth;

use App\Models\SecurityEvent;
use App\Models\TrustedDevice;
use App\Models\User;
use App\Notifications\LoginCodeNotification;
use App\SecurityEventType;
use App\Services\Auth\SecurityLog;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Notification;
use LogicException;
use Tests\TestCase;

/**
 * The rest of the launch hardening: the minimal security log (DEC-AUTH-008), the
 * closed public join request, the removed default WhatsApp number, and the privacy
 * page placeholder.
 */
class LaunchHardeningTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_the_security_log_never_holds_a_code_a_full_number_or_a_password(): void
    {
        Notification::fake();
        $patient = User::factory()->patient()->create();
        $guide = User::factory()->create();

        $this->post(route('login'), ['phone' => $patient->phone]);
        $code = Notification::sent($patient, LoginCodeNotification::class)->last()->code;
        $this->post(route('login.verify'), ['code' => $code === '000000' ? '111111' : '000000']);
        $this->post(route('login.verify'), ['code' => $code]);
        $this->post(route('logout'));
        $this->post(route('login'), ['phone' => '966500000055']);
        $this->post(route('staff.login'), ['email' => $guide->email, 'password' => 'a-wrong-password']);

        $stored = SecurityEvent::all()->toJson();
        $this->assertGreaterThanOrEqual(4, SecurityEvent::count());
        foreach ([$patient->phone, substr($patient->phone, 3), '966500000055', $code, 'a-wrong-password', $guide->email] as $secret) {
            $this->assertStringNotContainsString($secret, $stored);
        }
        $this->assertSame(substr($patient->phone, -2), SecurityEvent::where('type', 'code.issued')->where('user_id', $patient->id)->first()->phone_tail);
    }

    public function test_the_security_log_refuses_free_text_context(): void
    {
        $this->expectException(LogicException::class);

        app(SecurityLog::class)->record(SecurityEventType::CodeIssued, context: ['note' => 'الرمز 123456']);
    }

    public function test_entries_older_than_90_days_and_expired_trust_are_pruned(): void
    {
        $guide = User::factory()->create();
        app(SecurityLog::class)->record(SecurityEventType::StaffSignedIn, $guide);
        TrustedDevice::create(['user_id' => $guide->id, 'token_hash' => str_repeat('a', 64), 'expires_at' => now()->addDays(30), 'created_at' => now()]);

        $this->travel(91)->days();
        app(SecurityLog::class)->record(SecurityEventType::StaffSignedIn, $guide);

        $this->artisan('security-events:prune')->assertSuccessful();

        $this->assertSame(1, SecurityEvent::count());
        $this->assertSame(0, TrustedDevice::count());
    }

    public function test_the_public_join_request_is_closed(): void
    {
        $this->get('/staff/join')->assertNotFound();
        $this->post('/staff/join', ['name' => 'متقدم', 'email' => 'x@example.com'])->assertNotFound();
        $this->get(route('staff.login'))->assertOk()->assertDontSee('اطلب الانضمام');
    }

    public function test_no_whatsapp_number_means_no_whatsapp_link(): void
    {
        $config = file_get_contents(config_path('services.php'));
        $this->assertStringNotContainsString('966539564429', $config);
        $this->assertStringNotContainsString('966539564429', file_get_contents(base_path('.env.example')));

        view()->share('waNumber', null);
        $this->actingAs(User::factory()->patient()->create())->get(route('portal'))->assertOk()->assertDontSee('wa.me', false);
    }

    public function test_the_privacy_page_waits_for_the_association_text(): void
    {
        $this->get(route('privacy'))->assertOk()->assertSee('بعد اعتمادها من الجمعية');
        $this->get(route('home'))->assertSee(route('privacy'), false);
        $this->get(route('login'))->assertSee(route('privacy'), false);
    }
}
