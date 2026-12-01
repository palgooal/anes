<?php

namespace App\Http\Controllers;

use App\Services\Booking\BookingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * "My bookings" of a signed-in beneficiary, read-only (SIM-D05). A booking appears only
 * after its reference is entered from an account with the same proven phone.
 */
class MyBookingsController extends Controller
{
    public function __construct(private readonly BookingService $bookings) {}

    public function index(Request $request): View
    {
        return view('staff.bookings.mine', ['bookings' => $this->bookings->ownedBy($request->user())]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate(['reference' => ['required', 'string', 'max:20']], ['*' => 'اكتب الرقم المرجعي كما وصلك.']);

        // One answer for every failure: it must not reveal that a booking exists.
        return $this->bookings->claim($request->user(), $data['reference'])
            ? redirect()->route('portal.bookings')->with('status', 'أُضيف الحجز إلى حجوزاتك.')
            : back()->withErrors(['reference' => 'تعذّر إضافة الحجز. تأكد من الرقم المرجعي، ومن دخولك برقم الجوال الذي حجزت به.']);
    }
}
