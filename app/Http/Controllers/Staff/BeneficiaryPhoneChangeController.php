<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\PhoneNumber;
use App\Services\Auth\PhoneChangeRefused;
use App\Services\Auth\PhoneChanges;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Administration: a beneficiary's number change (DEC-AUTH-006). Request, approve after
 * a reliable identity check, or cancel. The number itself changes only when the
 * beneficiary confirms the new number with a code (PhoneChanges::complete).
 */
class BeneficiaryPhoneChangeController extends Controller
{
    public function __construct(private PhoneChanges $phoneChanges) {}

    public function store(Request $request, User $beneficiary): RedirectResponse
    {
        $request->merge(['new_phone' => PhoneNumber::normalize($request->input('new_phone'), $request->input('country')) ?? $request->input('new_phone')]);

        $validated = $request->validate([
            'new_phone' => ['required', 'regex:'.PhoneNumber::validationPattern()],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ], [
            'new_phone.required' => 'اكتب الرقم الجديد.',
            'new_phone.regex' => 'الرقم الجديد غير صحيح. اكتبه هكذا 05XXXXXXXX، وتأكد من اختيار الدولة.',
            'reason.required' => 'اكتب سبب الطلب وكيف وصل.',
            'reason.min' => 'اكتب سبباً واضحاً.',
        ]);

        return $this->attempt(fn () => $this->phoneChanges->request($request->user(), $beneficiary, $validated['new_phone'], $validated['reason']),
            'سُجّل طلب تغيير الرقم. لا يُعتمد إلا بعد التحقق من الهوية.');
    }

    public function approve(Request $request, User $beneficiary): RedirectResponse
    {
        $validated = $request->validate([
            'identity_verified' => ['accepted'],
            'verification_note' => ['required', 'string', 'min:10', 'max:500'],
        ], [
            'identity_verified.accepted' => 'أكّد أنك تحققت من هوية صاحب الحساب تحققاً موثوقاً.',
            'verification_note.required' => 'اكتب كيف تحققت من الهوية.',
            'verification_note.min' => 'اكتب وصفاً كافياً لطريقة التحقق.',
        ]);

        return $this->attempt(fn () => $this->phoneChanges->approve($request->user(), $beneficiary, $validated['verification_note']),
            'اعتُمد الطلب. يتغير الرقم حين يدخل المستفيد بالرقم الجديد ويؤكده بالرمز خلال '.(int) config('auth.phone_changes.approval_hours').' ساعة.');
    }

    public function cancel(Request $request, User $beneficiary): RedirectResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ], [
            'reason.required' => 'اكتب سبب الإلغاء.',
            'reason.min' => 'اكتب سبباً واضحاً.',
        ]);

        return $this->attempt(fn () => $this->phoneChanges->cancel($request->user(), $beneficiary, $validated['reason']),
            'أُلغي طلب تغيير الرقم.');
    }

    private function attempt(callable $action, string $success): RedirectResponse
    {
        try {
            $action();
        } catch (PhoneChangeRefused $refusal) {
            return back()->withInput()->withErrors(['phone_change' => $refusal->getMessage()]);
        }

        return back()->with('status', $success);
    }
}
