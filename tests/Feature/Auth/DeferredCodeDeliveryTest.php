<?php

namespace Tests\Feature\Auth;

use App\AccountStatus;
use App\Models\OneTimeCode;
use App\Models\SecurityEvent;
use App\Models\User;
use App\Notifications\LoginCodeNotification;
use App\Services\Auth\EarlyResponse;
use App\Services\Auth\PhoneChanges;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Defer\DeferredCallbackCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * LIM-AUTH-01: the beneficiary code is issued and sent after the response, once the
 * request is still the latest and the number still leads to the same eligible account.
 */
class DeferredCodeDeliveryTest extends TestCase
{
    use LazilyRefreshDatabase;

    /** Holds the callbacks deferred by the requests until the test releases them. */
    private DeferredCallbackCollection $held;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();

        $this->held = new class extends DeferredCallbackCollection
        {
            public function invokeWhen(?\Closure $when = null): void {}

            public function release(): void
            {
                parent::invokeWhen();
            }
        };
        $this->swap(DeferredCallbackCollection::class, $this->held);
    }

    public function test_nothing_is_issued_before_the_response_and_one_code_is_sent_after_it(): void
    {
        $patient = User::factory()->patient()->create();

        $this->post(route('login'), ['phone' => $patient->phone])->assertRedirect(route('login.verify'));

        $this->assertSame(0, OneTimeCode::count());
        Notification::assertNothingSent();
        $this->assertSame(1, $this->issueEvents());

        $this->held->release();
        $this->held->release();

        Notification::assertSentToTimes($patient, LoginCodeNotification::class, 1);
        $this->assertSame(1, OneTimeCode::count());
        $this->assertSame(1, $this->issueEvents());
    }

    public function test_registered_and_unknown_numbers_get_the_same_answer_and_only_the_registered_one_defers_work(): void
    {
        $patient = User::factory()->patient()->create();

        $registered = $this->post(route('login'), ['phone' => $patient->phone]);
        $this->assertCount(1, $this->held);
        $this->flushSession();

        $unknown = $this->post(route('login'), ['phone' => '966500000077']);

        $this->assertSame($registered->getStatusCode(), $unknown->getStatusCode());
        $this->assertSame($registered->headers->get('Location'), $unknown->headers->get('Location'));
        $this->assertCount(1, $this->held);
        $this->assertSame(2, $this->issueEvents());
    }

    public function test_a_request_that_waited_too_long_sends_nothing(): void
    {
        $patient = User::factory()->patient()->create();
        $this->post(route('login'), ['phone' => $patient->phone]);

        $this->travel((int) config('auth.one_time_codes.deferred_send_max_seconds') + 1)->seconds();
        $this->held->release();

        Notification::assertNothingSent();
        $this->assertSame(0, OneTimeCode::count());
        $this->assertTrue(SecurityEvent::where('type', 'code.refused')->where('context->reason', 'stale')->exists());
    }

    public function test_a_request_replaced_by_a_newer_one_sends_nothing_and_the_newer_one_sends_once(): void
    {
        $patient = User::factory()->patient()->create();
        $this->post(route('login'), ['phone' => $patient->phone]);
        $this->travel(61)->seconds();
        $this->post(route('login.resend'));

        $this->held->release();

        Notification::assertSentToTimes($patient, LoginCodeNotification::class, 1);
        $this->assertSame(1, OneTimeCode::count());
        $this->assertSame(2, $this->issueEvents());
    }

    public function test_no_code_is_sent_once_the_account_was_suspended_after_the_request(): void
    {
        $patient = User::factory()->patient()->create();
        $this->post(route('login'), ['phone' => $patient->phone]);

        $patient->update(['status' => AccountStatus::Suspended]);
        $this->held->release();

        Notification::assertNothingSent();
        $this->assertSame(0, OneTimeCode::count());
        $this->assertTrue(SecurityEvent::where('type', 'code.refused')->where('context->reason', 'not_eligible')->exists());
    }

    public function test_no_code_is_sent_once_the_number_moved_to_another_account(): void
    {
        $patient = User::factory()->patient()->create();
        $phone = $patient->phone;
        $this->post(route('login'), ['phone' => $phone]);

        $patient->update(['phone' => '966500000088']);
        $other = User::factory()->patient()->create(['phone' => $phone]);
        $this->held->release();

        Notification::assertNothingSent();
        $this->assertSame(0, $other->oneTimeCodes()->count() + $patient->oneTimeCodes()->count());
    }

    public function test_no_code_is_sent_to_a_new_number_whose_change_was_cancelled_after_the_request(): void
    {
        $admin = User::factory()->admin()->create();
        $patient = User::factory()->patient()->create();
        $changes = app(PhoneChanges::class);
        $changes->request($admin, $patient, '966500000099', 'lost phone');
        $changes->approve($admin, $patient, 'verified in person');

        $this->post(route('login'), ['phone' => '966500000099'])->assertRedirect(route('login.verify'));
        $changes->cancel($admin, $patient, 'request withdrawn');
        $this->held->release();

        Notification::assertNothingSent();
        $this->assertSame(0, OneTimeCode::count());
    }

    public function test_the_new_number_of_an_approved_change_still_gets_its_code(): void
    {
        $admin = User::factory()->admin()->create();
        $patient = User::factory()->patient()->create();
        $changes = app(PhoneChanges::class);
        $changes->request($admin, $patient, '966500000099', 'lost phone');
        $changes->approve($admin, $patient, 'verified in person');

        $this->post(route('login'), ['phone' => '966500000099']);
        $this->held->release();

        Notification::assertSentOnDemandTimes(LoginCodeNotification::class, 1);
        Notification::assertNotSentTo($patient, LoginCodeNotification::class);
    }

    public function test_a_wrong_code_does_the_same_database_work_for_registered_and_unknown_numbers(): void
    {
        $patient = User::factory()->patient()->create();
        $this->post(route('login'), ['phone' => $patient->phone]);
        $this->held->release();
        $code = Notification::sent($patient, LoginCodeNotification::class)->last()->code;
        $wrong = $code === '000000' ? '111111' : '000000';
        $registered = $this->queriesFor(fn () => $this->post(route('login.verify'), ['code' => $wrong]));

        $this->flushSession();
        $this->post(route('login'), ['phone' => '966500000077']);
        $unknown = $this->queriesFor(fn () => $this->post(route('login.verify'), ['code' => $wrong]));

        $this->assertSame($registered, $unknown);
    }

    public function test_production_without_an_early_response_keeps_the_beneficiary_sign_in_closed(): void
    {
        $earlyResponse = $this->partialMock(EarlyResponse::class, fn ($mock) => $mock->shouldReceive('isSupported')->andReturnFalse());
        $this->assertTrue($earlyResponse->allowsBeneficiarySignIn());
        $this->app['env'] = 'production';
        $this->assertFalse($earlyResponse->allowsBeneficiarySignIn());
        $this->app['env'] = 'testing';

        $this->mock(EarlyResponse::class, fn ($mock) => $mock->shouldReceive('allowsBeneficiarySignIn')->andReturnFalse());
        $patient = User::factory()->patient()->create();

        $this->post(route('login'), ['phone' => $patient->phone])->assertRedirect(route('login'))->assertSessionHasErrors('phone');

        $this->assertSame(0, $this->issueEvents());
        $this->assertCount(0, $this->held);
    }

    private function issueEvents(): int
    {
        return DB::table('otp_guard_events')->where('kind', 'issue')->count();
    }

    /**
     * The kinds of statement a request runs (select, update, insert...), in order.
     *
     * @return list<string>
     */
    private function queriesFor(callable $request): array
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $request();
        DB::disableQueryLog();

        return array_map(fn (array $query) => strtolower(strtok(ltrim($query['query']), ' ')), DB::getQueryLog());
    }
}
