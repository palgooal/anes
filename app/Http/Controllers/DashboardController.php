<?php

namespace App\Http\Controllers;

use App\AccountStatus;
use App\Models\User;
use App\UserRole;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The role dashboards. One view serves every role; the dashboard script
 * picks the panel from the "role" value passed here.
 */
class DashboardController extends Controller
{
    /**
     * /dashboard: send the user to their own page.
     */
    public function redirect(Request $request): RedirectResponse
    {
        return redirect()->route($request->user()->role->isBeneficiary() ? 'portal' : 'staff.dashboard');
    }

    public function show(Request $request): View
    {
        $user = $request->user();
        $role = $user->role;
        $patient = $role === UserRole::Companion ? $user->patient : $user;

        return view('dashboard', [
            'config' => [
                'role' => $role->panel(),
                'who' => $role->isStaff() ? $user->name.' · '.$role->label() : '',
                'kind' => $role === UserRole::Companion ? 'المرافق' : 'المريض',
                'patientName' => $patient?->name ?? $user->name,
                'companionName' => $role === UserRole::Companion ? $user->name : null,
                'waNumber' => config('services.whatsapp.number'),
                'teamUrl' => $user->can('manage-team') ? route('staff.team') : null,
                // REQ-WA-43: the WhatsApp settings tab, only for whoever holds the permission.
                'whatsappUrl' => $user->can('manage-whatsapp') ? route('staff.whatsapp') : null,
                // ANIS-SERVICES-001: the services tab, only for whoever holds the permission.
                'servicesUrl' => $user->can('manage-services') ? route('staff.services.index') : null,
                // Blade pages of the bookings, after the panel's first tab, by permission.
                'links' => array_values(array_filter([
                    $role->isBeneficiary() ? ['k' => 'bk', 'l' => 'حجوزاتي', 'href' => route('portal.bookings')] : null,
                    $user->can('manage-bookings') ? ['k' => 'bk', 'l' => 'الحجوزات', 'href' => route('staff.bookings.index')] : null,
                    $role->canProvideServices() && $user->can('use-availability') ? ['k' => 'avail', 'l' => 'توافري', 'href' => route('staff.availability.index')] : null,
                ])),
                'pendingCount' => $user->can('manage-team')
                    ? User::staff()->where('status', AccountStatus::Pending)->count()
                    : 0,
            ],
        ]);
    }
}
