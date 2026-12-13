<?php

namespace App\Http\Controllers\Staff;

use App\AuditAction;
use App\AuditSubject;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\PhoneChange;
use App\Models\User;
use App\PhoneNumber;
use App\SecurityEventType;
use App\Services\Auth\AccountAccess;
use App\Services\Auth\SecurityLog;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * A team member's number, changed by an administrator after checking who asks
 * (DEC-AUTH-006). Staff still sign in with a password, so the change applies at once;
 * every session, code and trusted device of the member is cut. Never one's own number.
 */
class TeamMemberPhoneController extends Controller
{
    public function __invoke(Request $request, User $member, AccountAccess $accountAccess, SecurityLog $securityLog): RedirectResponse
    {
        abort_unless($member->role->isStaff(), 404);

        if ($member->is($request->user())) {
            return back()->withErrors(['team' => 'لا يمكنك تغيير رقم حسابك أنت.']);
        }

        $request->merge(['phone' => PhoneNumber::normalize($request->input('phone'), $request->input('country')) ?? $request->input('phone')]);

        $validated = $request->validate([
            'phone' => ['required', 'regex:'.PhoneNumber::validationPattern()],
            'identity_verified' => ['accepted'],
            'reason' => ['required', 'string', 'min:10', 'max:500'],
        ], [
            'phone.required' => 'اكتب الرقم الجديد.',
            'phone.regex' => 'الرقم الجديد غير صحيح.',
            'identity_verified.accepted' => 'أكّد أنك تحققت من هوية العضو.',
            'reason.required' => 'اكتب السبب وكيف تحققت من الهوية.',
            'reason.min' => 'اكتب وصفاً كافياً.',
        ]);

        try {
            $changed = DB::transaction(function () use ($request, $member, $validated, $accountAccess, $securityLog) {
                $admin = User::whereKey($request->user()->id)->lockForUpdate()->first();
                abort_unless($admin && $admin->can('manage-team') && $admin->isActive(), 403);

                $member = User::whereKey($member->id)->lockForUpdate()->firstOrFail();
                $phone = $validated['phone'];

                if (User::where('phone', $phone)->lockForUpdate()->exists() || PhoneChange::open()->where('new_phone', $phone)->lockForUpdate()->exists()) {
                    return false;
                }

                $oldTail = substr((string) $member->phone, -2);
                $member->forceFill(['phone' => $phone])->save();

                AuditLog::record($admin, AuditAction::StaffPhoneChanged, AuditSubject::Account, $member->id, [
                    'phone_tail' => ['old' => $oldTail, 'new' => substr($phone, -2)],
                ], $validated['reason']);
                $securityLog->record(SecurityEventType::StaffPhoneChanged, $member, $phone, actor: $admin);
                $accountAccess->revoke($member, 'phone_changed', $admin);

                return true;
            });
        } catch (UniqueConstraintViolationException) {
            $changed = false;
        }

        if (! $changed) {
            return back()->withErrors(['team' => 'هذا الرقم مسجّل لحساب آخر أو لطلب تغيير مفتوح.']);
        }

        return back()->with('status', "غُيّر رقم {$member->name}، وأُنهيت جلساته وأجهزته الموثوقة.");
    }
}
