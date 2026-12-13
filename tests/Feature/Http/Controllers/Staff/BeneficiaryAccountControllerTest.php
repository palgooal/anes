<?php

namespace Tests\Feature\Http\Controllers\Staff;

use App\AccountStatus;
use App\AuditAction;
use App\CodePurpose;
use App\Models\AuditLog;
use App\Models\OneTimeCode;
use App\Models\PhoneChange;
use App\Models\SecurityEvent;
use App\Models\User;
use App\Notifications\LoginCodeNotification;
use App\PhoneChangeStatus;
use App\UserRole;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * The beneficiary accounts screen and the minimal number recovery (DEC-AUTH-006,
 * PND-AUTH-09 to 11): an administrator records the request, approves it only after an
 * attested identity check, and the number changes only when the beneficiary confirms
 * the new number with its code. Then every earlier way in is cut.
 */
class BeneficiaryAccountControllerTest extends TestCase
{
    use LazilyRefreshDatabase;

    private const NEW_PHONE = '966511112222';

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        $this->admin = User::factory()->admin()->create();
    }

    public function test_only_an_active_administrator_reaches_the_screen(): void
    {
        $this->actingAs($this->admin)->get(route('staff.beneficiaries.index'))->assertOk();

        $this->actingAs(User::factory()->create())->get(route('staff.beneficiaries.index'))->assertForbidden();
        $this->post(route('staff.beneficiaries.store'), ['name' => 'محاولة', 'phone' => '0512345678'])->assertForbidden();

        // A suspended administrator and a beneficiary never reach it either (sent away before the gate).
        foreach ([User::factory()->admin()->suspended()->create(), User::factory()->patient()->create()] as $user) {
            $this->actingAs($user)->get(route('staff.beneficiaries.index'))->assertRedirect();
            $this->post(route('staff.beneficiaries.store'), ['name' => 'محاولة', 'phone' => '0512345678'])->assertRedirect();
        }

        $this->assertSame(0, User::where('phone', '966512345678')->count());
    }

    public function test_an_administrator_registers_a_patient_and_a_companion(): void
    {
        $this->actingAs($this->admin)
            ->post(route('staff.beneficiaries.store'), ['name' => 'مريض تجريبي', 'phone' => '0512345678', 'country' => '966'])
            ->assertRedirect();
        $patient = User::firstWhere('phone', '966512345678');
        $this->assertSame(UserRole::Patient, $patient->role);
        $this->assertSame(AccountStatus::Active, $patient->status);

        $this->post(route('staff.beneficiaries.store'), ['name' => 'مرافق تجريبي', 'phone' => '0587654321', 'country' => '966', 'patient_phone' => '0512345678']);
        $companion = User::firstWhere('phone', '966587654321');
        $this->assertSame(UserRole::Companion, $companion->role);
        $this->assertSame($patient->id, $companion->patient_id);

        $entry = AuditLog::where('action', AuditAction::AccountCreated)->where('subject_id', $patient->id)->sole();
        $this->assertSame(['old' => null, 'new' => '78'], $entry->changes['phone_tail']);
        $this->assertStringNotContainsString('512345678', json_encode($entry->changes));

        $this->post(route('staff.beneficiaries.store'), ['name' => 'رقم مكرر', 'phone' => '0512345678', 'country' => '966'])
            ->assertSessionHasErrors(['phone' => 'هذا الرقم مسجّل لحساب آخر.']);
    }

    public function test_suspending_needs_a_reason_and_cuts_the_beneficiary_out(): void
    {
        config(['session.driver' => 'database']);
        $patient = User::factory()->patient()->create();
        DB::table('sessions')->insert(['id' => 'patient-phone', 'user_id' => $patient->id, 'payload' => '', 'last_activity' => now()->timestamp]);

        $this->actingAs($this->admin)->patch(route('staff.beneficiaries.status', $patient), ['status' => 'suspended'])
            ->assertSessionHasErrors('reason');
        $this->patch(route('staff.beneficiaries.status', $patient), ['status' => 'suspended', 'reason' => 'طلب من المستفيد نفسه'])
            ->assertSessionHasNoErrors();

        $this->assertSame(AccountStatus::Suspended, $patient->fresh()->status);
        $this->assertSame(0, DB::table('sessions')->where('user_id', $patient->id)->count());
        $this->assertSame('طلب من المستفيد نفسه', AuditLog::where('action', AuditAction::AccountStatusChanged)->sole()->reason);
    }

    public function test_the_number_changes_only_after_approval_and_confirmation_with_the_new_number(): void
    {
        $patient = User::factory()->patient()->create();
        $oldPhone = $patient->phone;
        // A code of another purpose: a new login code would replace a login one anyway.
        $openCode = OneTimeCode::factory()->for($patient)->create(['purpose' => CodePurpose::TwoFactor]);

        $this->actingAs($this->admin)->post(route('staff.beneficiaries.phone-change.store', $patient), ['new_phone' => '0511112222', 'country' => '966', 'reason' => 'فقد الجوال، وصل الطلب عبر القناة الرسمية'])
            ->assertSessionHasNoErrors();
        $this->assertSame(PhoneChangeStatus::Pending, PhoneChange::sole()->status);
        $this->post(route('logout'));

        // Pending: the new number receives nothing, and sees the same screen as any number.
        $this->post(route('login'), ['phone' => self::NEW_PHONE])->assertRedirect(route('login.verify'));
        Notification::assertNothingSent();
        $this->travel(61)->seconds();

        // Approval needs the attestation and a note on how identity was checked.
        $this->actingAs($this->admin)->post(route('staff.beneficiaries.phone-change.approve', $patient), ['verification_note' => 'اتصال بالرقم المسجّل في ملف المستشفى'])
            ->assertSessionHasErrors('identity_verified');
        $this->post(route('staff.beneficiaries.phone-change.approve', $patient), ['identity_verified' => '1', 'verification_note' => 'اتصال بالرقم المسجّل في ملف المستشفى'])
            ->assertSessionHasNoErrors();
        $this->assertSame($oldPhone, $patient->fresh()->phone, 'Approval alone changes nothing.');
        $this->post(route('logout'));

        $this->post(route('login'), ['phone' => self::NEW_PHONE])->assertRedirect(route('login.verify'));
        $code = null;
        Notification::assertSentOnDemand(LoginCodeNotification::class, function (LoginCodeNotification $notification, array $channels, AnonymousNotifiable $notifiable) use (&$code) {
            $code = $notification->code;

            return $notifiable->routeNotificationFor('whatsapp') === self::NEW_PHONE;
        });
        Notification::assertNotSentTo($patient, LoginCodeNotification::class);

        $this->post(route('login.verify'), ['code' => $code])->assertRedirect(route('portal'));

        $this->assertAuthenticatedAs($patient);
        $this->assertSame(self::NEW_PHONE, $patient->fresh()->phone);
        $this->assertSame(PhoneChangeStatus::Completed, PhoneChange::sole()->status);
        $this->assertNotNull($openCode->fresh()->invalidated_at, 'Earlier codes are cut.');
        $this->assertSame(1, AuditLog::where('action', AuditAction::PhoneChangeCompleted)->count());
        $this->assertSame('اتصال بالرقم المسجّل في ملف المستشفى', AuditLog::where('action', AuditAction::PhoneChangeApproved)->sole()->reason);
        $this->assertTrue(SecurityEvent::where('type', 'access.revoked')->where('user_id', $patient->id)->exists());
    }

    public function test_an_expired_approval_sends_nothing_and_keeps_the_old_number(): void
    {
        $patient = User::factory()->patient()->create();
        $this->requestAndApprove($patient);

        $this->travel(73)->hours();
        $this->post(route('login'), ['phone' => self::NEW_PHONE])->assertRedirect(route('login.verify'));

        Notification::assertNothingSent();
        $this->assertNotSame(self::NEW_PHONE, $patient->fresh()->phone);
    }

    public function test_the_new_number_may_not_belong_to_another_account_or_open_request(): void
    {
        $patient = User::factory()->patient()->create();
        $other = User::factory()->patient()->create();
        $third = User::factory()->patient()->create();

        $this->actingAs($this->admin)->post(route('staff.beneficiaries.phone-change.store', $patient), ['new_phone' => $other->phone, 'reason' => 'رقم مستخدم'])
            ->assertSessionHasErrors(['phone_change' => 'هذا الرقم مسجّل لحساب آخر أو لطلب آخر مفتوح.']);

        $this->post(route('staff.beneficiaries.phone-change.store', $patient), ['new_phone' => '0511112222', 'country' => '966', 'reason' => 'طلب أول'])->assertSessionHasNoErrors();
        $this->post(route('staff.beneficiaries.phone-change.store', $third), ['new_phone' => '0511112222', 'country' => '966', 'reason' => 'طلب ثان'])
            ->assertSessionHasErrors('phone_change');

        $this->post(route('staff.beneficiaries.store'), ['name' => 'حساب جديد', 'phone' => '0511112222', 'country' => '966'])
            ->assertSessionHasErrors('phone');
    }

    public function test_a_number_taken_before_confirmation_stops_the_change(): void
    {
        $patient = User::factory()->patient()->create();
        $this->requestAndApprove($patient);
        $this->post(route('login'), ['phone' => self::NEW_PHONE]);
        $code = null;
        Notification::assertSentOnDemand(LoginCodeNotification::class, function (LoginCodeNotification $notification) use (&$code) {
            $code = $notification->code;

            return true;
        });

        User::factory()->patient()->create(['phone' => self::NEW_PHONE]);

        $this->post(route('login.verify'), ['code' => $code])->assertRedirect(route('login'));
        $this->assertGuest();
        $this->assertNotSame(self::NEW_PHONE, $patient->fresh()->phone);
    }

    public function test_cancelling_needs_a_reason_and_closes_the_request(): void
    {
        $patient = User::factory()->patient()->create();
        $this->requestAndApprove($patient);

        $this->actingAs($this->admin)->post(route('staff.beneficiaries.phone-change.cancel', $patient), ['reason' => 'تراجع المستفيد'])->assertSessionHasNoErrors();

        $this->assertSame(PhoneChangeStatus::Cancelled, PhoneChange::sole()->status);
        $this->post(route('logout'));
        $this->post(route('login'), ['phone' => self::NEW_PHONE]);
        Notification::assertNothingSent();
    }

    public function test_an_administrator_never_changes_their_own_number(): void
    {
        $this->actingAs($this->admin)->patch(route('staff.team.phone', $this->admin), ['phone' => '0511112222', 'country' => '966', 'identity_verified' => '1', 'reason' => 'تغيير رقمي الشخصي'])
            ->assertSessionHasErrors(['team' => 'لا يمكنك تغيير رقم حسابك أنت.']);
        $this->assertNotSame(self::NEW_PHONE, $this->admin->fresh()->phone);
    }

    public function test_a_staff_number_change_is_attested_audited_and_cuts_access(): void
    {
        $guide = User::factory()->create();
        $openCode = OneTimeCode::factory()->for($guide)->create();

        $this->actingAs($this->admin)->patch(route('staff.team.phone', $guide), ['phone' => '0511112222', 'country' => '966', 'reason' => 'تحقق بالاتصال المرئي'])
            ->assertSessionHasErrors('identity_verified');
        $this->patch(route('staff.team.phone', $guide), ['phone' => '0511112222', 'country' => '966', 'identity_verified' => '1', 'reason' => 'تحقق بالاتصال المرئي'])
            ->assertSessionHasNoErrors();

        $this->assertSame(self::NEW_PHONE, $guide->fresh()->phone);
        $this->assertNotNull($openCode->fresh()->invalidated_at);
        $this->assertSame(['old' => substr((string) $guide->phone, -2), 'new' => '22'], AuditLog::where('action', AuditAction::StaffPhoneChanged)->sole()->changes['phone_tail']);
    }

    private function requestAndApprove(User $beneficiary): void
    {
        $this->actingAs($this->admin)->post(route('staff.beneficiaries.phone-change.store', $beneficiary), ['new_phone' => '0511112222', 'country' => '966', 'reason' => 'فقد الجوال'])
            ->assertSessionHasNoErrors();
        $this->post(route('staff.beneficiaries.phone-change.approve', $beneficiary), ['identity_verified' => '1', 'verification_note' => 'اتصال بالرقم المسجّل في ملف المستشفى'])
            ->assertSessionHasNoErrors();
        $this->post(route('logout'));
    }
}
