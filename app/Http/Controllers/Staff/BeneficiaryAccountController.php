<?php

namespace App\Http\Controllers\Staff;

use App\AccountStatus;
use App\AuditAction;
use App\AuditSubject;
use App\Http\Controllers\Controller;
use App\Http\Requests\Staff\StoreBeneficiaryRequest;
use App\Models\AuditLog;
use App\Models\PhoneChange;
use App\Models\User;
use App\PhoneNumber;
use App\SecurityEventType;
use App\Services\Auth\AccountAccess;
use App\Services\Auth\SecurityLog;
use App\UserRole;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Administration: beneficiary accounts (DEC-AUTH-006). Listing and searching, adding a
 * patient or a companion, suspending and reactivating with a reason. Number changes
 * go through BeneficiaryPhoneChangeController. Every change is audited.
 */
class BeneficiaryAccountController extends Controller
{
    public function index(Request $request): View
    {
        $status = AccountStatus::tryFrom($request->string('status')->toString());
        $search = trim($request->string('q')->toString());
        $searchDigits = ltrim(PhoneNumber::digits($search), '0');

        $beneficiaries = User::whereIn('role', UserRole::beneficiaries())
            ->when($status, fn ($query) => $query->where('status', $status))
            ->when($search !== '', fn ($query) => $query->where(function ($query) use ($search, $searchDigits) {
                $query->where('name', 'like', "%{$search}%")
                    ->when(strlen($searchDigits) >= 3, fn ($query) => $query->orWhere('phone', 'like', "%{$searchDigits}%"));
            }))
            ->with('patient:id,name')
            ->orderBy('name')
            ->paginate(20)
            ->withQueryString();

        return view('staff.beneficiaries.index', [
            'beneficiaries' => $beneficiaries,
            'status' => $status,
            'search' => $search,
            'countries' => PhoneNumber::allowedCountries(),
        ]);
    }

    public function store(StoreBeneficiaryRequest $request, SecurityLog $securityLog): RedirectResponse
    {
        $patient = null;

        if ($request->validated('patient_phone')) {
            $patient = User::where('role', UserRole::Patient)->where('phone', $request->validated('patient_phone'))->first();

            if (! $patient) {
                return back()->withInput()->withErrors(['patient_phone' => 'لا يوجد مريض مسجّل بهذا الرقم.']);
            }
        }

        try {
            $beneficiary = DB::transaction(function () use ($request, $patient, $securityLog) {
                $admin = $this->lockAdmin($request->user());
                $phone = (string) $request->validated('phone');

                if (PhoneChange::open()->where('new_phone', $phone)->lockForUpdate()->exists()) {
                    return null;
                }

                $beneficiary = User::create([
                    'name' => $request->validated('name'),
                    'phone' => $phone,
                    'role' => $patient ? UserRole::Companion : UserRole::Patient,
                    'status' => AccountStatus::Active,
                    'patient_id' => $patient?->id,
                ]);

                AuditLog::record($admin, AuditAction::AccountCreated, AuditSubject::Account, $beneficiary->id, [
                    'role' => ['old' => null, 'new' => $beneficiary->role->value],
                    'phone_tail' => ['old' => null, 'new' => substr($phone, -2)],
                    'patient_id' => ['old' => null, 'new' => $patient?->id],
                ]);
                $securityLog->record(SecurityEventType::AccountCreated, $beneficiary, $phone, actor: $admin);

                return $beneficiary;
            });
        } catch (UniqueConstraintViolationException) {
            $beneficiary = null;
        }

        if (! $beneficiary) {
            return back()->withInput()->withErrors(['phone' => 'هذا الرقم مسجّل لحساب آخر أو لطلب تغيير رقم مفتوح.']);
        }

        return redirect()->route('staff.beneficiaries.show', $beneficiary)
            ->with('status', "سُجّل {$beneficiary->name} ({$beneficiary->role->label()}). يدخل برقمه من صفحة الدخول.");
    }

    public function show(User $beneficiary): View
    {
        abort_unless($beneficiary->role->isBeneficiary(), 404);

        $beneficiary->load('patient:id,name');

        return view('staff.beneficiaries.show', [
            'beneficiary' => $beneficiary,
            'change' => PhoneChange::open()->where('user_id', $beneficiary->id)->latest('id')->first(),
            'history' => AuditLog::where('subject_type', AuditSubject::Account)->where('subject_id', $beneficiary->id)
                ->with('actor:id,name')->latest('id')->limit(20)->get(),
            'countries' => PhoneNumber::allowedCountries(),
        ]);
    }

    /**
     * Suspend or reactivate, with a reason. Suspending cuts every session and code at once.
     */
    public function updateStatus(Request $request, User $beneficiary, AccountAccess $accountAccess, SecurityLog $securityLog): RedirectResponse
    {
        abort_unless($beneficiary->role->isBeneficiary(), 404);

        $validated = $request->validate([
            'status' => ['required', Rule::enum(AccountStatus::class)->only([AccountStatus::Active, AccountStatus::Suspended])],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ], [
            'reason.required' => 'اكتب سبب تغيير الحالة.',
            'reason.min' => 'اكتب سبباً واضحاً.',
        ]);

        $newStatus = AccountStatus::from($validated['status']);

        DB::transaction(function () use ($request, $beneficiary, $newStatus, $validated, $accountAccess, $securityLog) {
            $admin = $this->lockAdmin($request->user());
            $beneficiary = User::whereKey($beneficiary->id)->lockForUpdate()->firstOrFail();
            $oldStatus = $beneficiary->status;

            if ($oldStatus === $newStatus) {
                return;
            }

            $beneficiary->update(['status' => $newStatus]);

            AuditLog::record($admin, AuditAction::AccountStatusChanged, AuditSubject::Account, $beneficiary->id, [
                'status' => ['old' => $oldStatus->value, 'new' => $newStatus->value],
            ], $validated['reason']);
            $securityLog->record(SecurityEventType::AccountStatusChanged, $beneficiary, context: ['status' => $newStatus->value], actor: $admin);

            if ($newStatus === AccountStatus::Suspended) {
                $accountAccess->revoke($beneficiary, 'suspended', $admin);
            }
        });

        return back()->with('status', $newStatus === AccountStatus::Suspended
            ? "أُوقف حساب {$beneficiary->name}، وأُنهيت جلساته."
            : "فُعّل حساب {$beneficiary->name}.");
    }

    /**
     * The acting administrator, locked and re-checked inside the transaction.
     */
    private function lockAdmin(User $user): User
    {
        $admin = User::whereKey($user->id)->lockForUpdate()->first();

        abort_unless($admin && $admin->can('manage-beneficiaries'), 403);

        return $admin;
    }
}
