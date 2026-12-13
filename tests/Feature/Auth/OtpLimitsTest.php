<?php

namespace Tests\Feature\Auth;

use App\CodePurpose;
use App\Models\User;
use App\Notifications\LoginCodeNotification;
use App\Services\Auth\OtpLimiter;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Sign-in code limits and the escalating lock (DEC-AUTH-002, DEC-AUTH-003, PND-AUTH-01),
 * and the same visible behaviour for registered, unknown and suspended numbers
 * (DEC-AUTH-005, PND-AUTH-07). Real concurrency: OtpLimiterConcurrencyTest (MariaDB).
 */
class OtpLimitsTest extends TestCase
{
    use LazilyRefreshDatabase;

    private const DAILY_LIMIT = ['phone' => 'تعذّر إرسال رمز جديد الآن. حاول لاحقاً.'];

    private const DEAD = ['code' => 'انتهت صلاحية الرمز. اطلب رمزاً جديداً.'];

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
    }

    public function test_a_number_gets_ten_codes_in_24_hours_then_a_neutral_refusal(): void
    {
        $patient = User::factory()->patient()->create();

        foreach (range(1, 10) as $request) {
            $this->post(route('login'), ['phone' => $patient->phone])->assertRedirect(route('login.verify'));
            $this->travel(61)->seconds();
        }

        $this->from(route('login'))->post(route('login'), ['phone' => $patient->phone])->assertSessionHasErrors(self::DAILY_LIMIT);
        Notification::assertSentToTimes($patient, LoginCodeNotification::class, 10);

        $this->travel(24)->hours();
        $this->post(route('login'), ['phone' => $patient->phone])->assertRedirect(route('login.verify'));
        Notification::assertSentToTimes($patient, LoginCodeNotification::class, 11);
    }

    public function test_an_unknown_and_a_suspended_number_hit_the_same_limit_with_the_same_answer(): void
    {
        $suspended = User::factory()->patient()->suspended()->create();

        foreach (['966500000077', $suspended->phone] as $phone) {
            foreach (range(1, 10) as $request) {
                $this->post(route('login'), ['phone' => $phone])->assertRedirect(route('login.verify'))->assertSessionHasNoErrors();
                $this->travel(61)->seconds();
            }

            $this->from(route('login'))->post(route('login'), ['phone' => $phone])->assertSessionHasErrors(self::DAILY_LIMIT);
        }

        Notification::assertNothingSent();
    }

    public function test_the_first_request_also_waits_a_minute(): void
    {
        $patient = User::factory()->patient()->create();
        $other = User::factory()->patient()->create();

        $this->post(route('login'), ['phone' => $patient->phone])->assertRedirect(route('login.verify'));
        // The same number again: back to its code screen, no second code (GAP-AUTH-17).
        $this->post(route('login'), ['phone' => $patient->phone])->assertRedirect(route('login.verify'));
        Notification::assertSentToTimes($patient, LoginCodeNotification::class, 1);

        // Another number counts apart.
        $this->post(route('login'), ['phone' => $other->phone])->assertRedirect(route('login.verify'));
        Notification::assertSentToTimes($other, LoginCodeNotification::class, 1);
    }

    public function test_three_killed_codes_lock_15_minutes_then_one_hour_then_24_hours(): void
    {
        $patient = User::factory()->patient()->create();

        $this->killCodes($patient->phone, 2);
        $this->killCode($patient->phone)->assertViewIs('auth.locked')->assertViewHas('seconds', 900);

        // Locked: no new code, and the right code of an earlier screen is refused.
        $this->post(route('login'), ['phone' => $patient->phone])->assertViewIs('auth.locked');

        $this->travel(15)->minutes();
        $this->killCodes($patient->phone, 2);
        $this->killCode($patient->phone)->assertViewIs('auth.locked')->assertViewHas('seconds', 3600);

        $this->travel(61)->minutes();
        $this->killCodes($patient->phone, 2);
        $this->killCode($patient->phone)->assertViewIs('auth.locked')->assertViewHas('seconds', 86400);
        $this->assertGuest();
    }

    public function test_an_unknown_number_locks_exactly_like_a_registered_one(): void
    {
        $this->killCodes('966500000088', 2);
        $this->killCode('966500000088')->assertViewIs('auth.locked')->assertViewHas('seconds', 900);
        $this->post(route('login'), ['phone' => '966500000088'])->assertViewIs('auth.locked');
    }

    public function test_the_unsent_code_screen_counts_wrong_codes_like_a_real_one(): void
    {
        $this->post(route('login'), ['phone' => '966500000099']);

        $this->from(route('login.verify'))->post(route('login.verify'), ['code' => '123456'])
            ->assertSessionHasErrors(['code' => 'الرمز غير صحيح. بقي لك ٤ محاولات.']);

        foreach (range(1, 3) as $attempt) {
            $this->post(route('login.verify'), ['code' => '123456']);
        }

        $this->post(route('login.verify'), ['code' => '123456'])->assertSessionHasErrors(self::DEAD);
        $this->post(route('login.verify'), ['code' => '123456'])->assertSessionHasErrors(self::DEAD);
    }

    public function test_a_sign_in_starts_the_strikes_over(): void
    {
        $patient = User::factory()->patient()->create();

        $this->killCodes($patient->phone, 2);
        $this->post(route('login'), ['phone' => $patient->phone]);
        $this->post(route('login.verify'), ['code' => $this->sentCode($patient)])->assertRedirect(route('portal'));
        $this->post(route('logout'));

        $this->travel(61)->seconds();
        $this->killCode($patient->phone)->assertSessionHasErrors(self::DEAD);
    }

    public function test_each_purpose_counts_apart(): void
    {
        $limiter = app(OtpLimiter::class);

        $this->assertNotSame($limiter->subjectFor(CodePurpose::Login, '966500000001'), $limiter->subjectFor(CodePurpose::TwoFactor, '966500000001'));
        $this->assertDoesNotMatchRegularExpression('/966500000001/', $limiter->subjectFor(CodePurpose::Login, '966500000001'));
    }

    private function killCodes(string $phone, int $count): void
    {
        foreach (range(1, $count) as $code) {
            $this->killCode($phone)->assertSessionHasErrors(self::DEAD);
        }
    }

    /**
     * Ask for a code, then send five wrong codes. Returns the answer to the fifth.
     */
    private function killCode(string $phone): TestResponse
    {
        $this->post(route('login'), ['phone' => $phone])->assertRedirect(route('login.verify'));

        $user = User::where('phone', $phone)->first();
        $sent = $user ? Notification::sent($user, LoginCodeNotification::class)->last()?->code : null;
        $wrong = $sent === '000000' ? '111111' : '000000';

        foreach (range(1, 4) as $attempt) {
            $this->post(route('login.verify'), ['code' => $wrong]);
        }

        $answer = $this->post(route('login.verify'), ['code' => $wrong]);
        $this->travel(61)->seconds();

        return $answer;
    }

    private function sentCode(User $user): string
    {
        return Notification::sent($user, LoginCodeNotification::class)->last()->code;
    }
}
