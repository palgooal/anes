<?php

namespace App\Services\Auth;

use App\AuditAction;
use App\AuditSubject;
use App\Models\AuditLog;
use App\Models\PhoneChange;
use App\Models\User;
use App\PhoneChangeStatus;
use App\SecurityEventType;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use SensitiveParameter;

/**
 * The minimal recovery of a beneficiary's number (DEC-AUTH-006, PND-AUTH-09 to 11):
 *
 * 1. An administrator records the request (it arrives on the official WhatsApp channel).
 * 2. An administrator approves it only after a reliable identity check, attested with a
 *    note on how it was done. A name and a booking reference or date are not enough on
 *    their own; without a reliable check the request stays pending.
 * 3. The beneficiary signs in with the new number and its code: only then does the number
 *    change, and every session, code and trust of the account is cut.
 *
 * Confirming the new number never proves on its own that the old account is theirs: the
 * approval does. The new number may not belong to another account or another open
 * change, and no administrator acts on their own account. Each step is audited.
 */
class PhoneChanges
{
    public function __construct(
        private AccountAccess $accountAccess,
        private SecurityLog $securityLog,
    ) {}

    /**
     * @throws PhoneChangeRefused
     */
    public function request(User $admin, User $beneficiary, #[SensitiveParameter] string $newPhone, string $reason): PhoneChange
    {
        return DB::transaction(function () use ($admin, $beneficiary, $newPhone, $reason) {
            $beneficiary = $this->lockBeneficiary($admin, $beneficiary);

            if (PhoneChange::open()->where('user_id', $beneficiary->id)->lockForUpdate()->exists()) {
                throw new PhoneChangeRefused('يوجد طلب تغيير رقم مفتوح لهذا الحساب. ألغِه أولاً.');
            }

            if ($beneficiary->phone === $newPhone) {
                throw new PhoneChangeRefused('الرقم الجديد هو الرقم الحالي نفسه.');
            }

            $this->ensureNumberIsFree($newPhone);

            $change = PhoneChange::create([
                'user_id' => $beneficiary->id,
                'new_phone' => $newPhone,
                'status' => PhoneChangeStatus::Pending,
                'requested_by' => $admin->id,
            ]);

            AuditLog::record($admin, AuditAction::PhoneChangeRequested, AuditSubject::Account, $beneficiary->id, [
                'phone_tail' => ['old' => substr((string) $beneficiary->phone, -2), 'new' => substr($newPhone, -2)],
            ], $reason);
            $this->securityLog->record(SecurityEventType::PhoneChangeRequested, $beneficiary, $newPhone, actor: $admin);

            return $change;
        });
    }

    /**
     * @throws PhoneChangeRefused
     */
    public function approve(User $admin, User $beneficiary, string $verificationNote): PhoneChange
    {
        return DB::transaction(function () use ($admin, $beneficiary, $verificationNote) {
            $beneficiary = $this->lockBeneficiary($admin, $beneficiary);
            $change = $this->openChange($beneficiary);

            if ($change->status !== PhoneChangeStatus::Pending) {
                throw new PhoneChangeRefused('اعتُمد هذا الطلب من قبل.');
            }

            $this->ensureNumberIsFree($change->new_phone, $change->id);

            $change->update([
                'status' => PhoneChangeStatus::Approved,
                'approved_by' => $admin->id,
                'approved_at' => now(),
                'expires_at' => now()->addHours((int) config('auth.phone_changes.approval_hours')),
            ]);

            AuditLog::record($admin, AuditAction::PhoneChangeApproved, AuditSubject::Account, $beneficiary->id, null, $verificationNote);
            $this->securityLog->record(SecurityEventType::PhoneChangeApproved, $beneficiary, $change->new_phone, actor: $admin);

            return $change;
        });
    }

    /**
     * @throws PhoneChangeRefused
     */
    public function cancel(User $admin, User $beneficiary, string $reason): void
    {
        DB::transaction(function () use ($admin, $beneficiary, $reason) {
            $beneficiary = $this->lockBeneficiary($admin, $beneficiary);
            $change = $this->openChange($beneficiary);

            $change->update(['status' => PhoneChangeStatus::Cancelled, 'cancelled_at' => now()]);

            AuditLog::record($admin, AuditAction::PhoneChangeCancelled, AuditSubject::Account, $beneficiary->id, null, $reason);
            $this->securityLog->record(SecurityEventType::PhoneChangeCancelled, $beneficiary, actor: $admin);
        });
    }

    /**
     * The beneficiary confirmed the new number with its code: change it and cut every
     * earlier way in. Returns the updated user, or null when the change can no longer be
     * completed (cancelled, expired, the number taken meanwhile, the account suspended).
     */
    public function complete(int $changeId, User $beneficiary, #[SensitiveParameter] string $newPhone): ?User
    {
        try {
            return DB::transaction(function () use ($changeId, $beneficiary, $newPhone) {
                $user = User::whereKey($beneficiary->id)->lockForUpdate()->first();
                $change = PhoneChange::whereKey($changeId)->where('user_id', $beneficiary->id)->lockForUpdate()->first();

                if (! $user || ! $change || ! $change->isUsable() || $change->new_phone !== $newPhone
                    || ! $user->isActive() || ! $user->role->isBeneficiary()
                    || User::where('phone', $newPhone)->whereKeyNot($user->id)->exists()) {
                    return null;
                }

                $oldTail = substr((string) $user->phone, -2);
                $user->forceFill(['phone' => $newPhone])->save();
                $change->update(['status' => PhoneChangeStatus::Completed, 'completed_at' => now()]);

                AuditLog::record($user, AuditAction::PhoneChangeCompleted, AuditSubject::Account, $user->id, [
                    'phone_tail' => ['old' => $oldTail, 'new' => substr($newPhone, -2)],
                ]);
                $this->securityLog->record(SecurityEventType::PhoneChangeCompleted, $user, $newPhone);
                $this->accountAccess->revoke($user, 'phone_changed');

                return $user;
            });
        } catch (UniqueConstraintViolationException) {
            return null;
        }
    }

    /**
     * A beneficiary account, locked, that the administrator may act on.
     *
     * @throws PhoneChangeRefused
     */
    private function lockBeneficiary(User $admin, User $beneficiary): User
    {
        $actor = User::whereKey($admin->id)->lockForUpdate()->first();

        if (! $actor || ! $actor->can('manage-beneficiaries')) {
            throw new PhoneChangeRefused('لم تعد تملك صلاحية إدارة حسابات المستفيدين.');
        }

        if ($actor->is($beneficiary)) {
            throw new PhoneChangeRefused('لا يمكنك تغيير رقم حسابك أنت.');
        }

        $beneficiary = User::whereKey($beneficiary->id)->lockForUpdate()->first();

        if (! $beneficiary || ! $beneficiary->role->isBeneficiary()) {
            throw new PhoneChangeRefused('هذا ليس حساب مستفيد.');
        }

        return $beneficiary;
    }

    /**
     * @throws PhoneChangeRefused
     */
    private function openChange(User $beneficiary): PhoneChange
    {
        $change = PhoneChange::open()->where('user_id', $beneficiary->id)->lockForUpdate()->latest('id')->first();

        if (! $change) {
            throw new PhoneChangeRefused('لا يوجد طلب تغيير رقم مفتوح لهذا الحساب.');
        }

        return $change;
    }

    /**
     * @throws PhoneChangeRefused
     */
    private function ensureNumberIsFree(#[SensitiveParameter] string $phone, ?int $exceptChangeId = null): void
    {
        $taken = User::where('phone', $phone)->lockForUpdate()->exists()
            || PhoneChange::open()->where('new_phone', $phone)
                ->when($exceptChangeId, fn ($query) => $query->whereKeyNot($exceptChangeId))
                ->lockForUpdate()->exists();

        if ($taken) {
            throw new PhoneChangeRefused('هذا الرقم مسجّل لحساب آخر أو لطلب آخر مفتوح.');
        }
    }
}
