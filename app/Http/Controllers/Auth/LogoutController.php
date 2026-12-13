<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\Auth\AccountAccess;
use App\Services\Auth\TrustedDevices;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class LogoutController extends Controller
{
    /**
     * Sign out and return to the login screen the user came from.
     */
    public function __invoke(Request $request): RedirectResponse
    {
        $isBeneficiary = (bool) $request->user()?->role->isBeneficiary();

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route($isBeneficiary ? 'login' : 'staff.login');
    }

    /**
     * Sign out on every device (DEC-AUTH-004): every session, open code and trusted
     * device of the account is cut, this one included.
     */
    public function everywhere(Request $request, AccountAccess $accountAccess, TrustedDevices $trustedDevices): RedirectResponse
    {
        $user = $request->user();
        $accountAccess->revoke($user, 'user_request', $user);
        $trustedDevices->forgetCookie();

        return $this->__invoke($request)->with('status', 'سُجّل خروجك من جميع الأجهزة.');
    }
}
