<?php

namespace App\Http\Controllers;

use App\Services\Booking\BookingService;
use App\Services\Catalog\ActiveServices;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;
use Throwable;

/**
 * The public site: the active services (BKE-FR-01) and whether booking is open.
 */
class HomeController extends Controller
{
    public function __invoke(ActiveServices $services, BookingService $booking): View
    {
        try {
            $list = $services->all();
            $mode = $booking->openMode();
        } catch (Throwable $failure) {
            // The site stays readable without its database; booking then stays closed.
            Log::error('The active services could not be read.', ['exception' => $failure::class]);
            $list = [];
            $mode = null;
        }

        return view('home', ['booking' => [
            'open' => $mode !== null,
            'demo' => $mode === 'demo',
            'services' => $list,
            'slotsUrl' => route('booking.slots'),
            'startUrl' => route('booking.start'),
            'resendUrl' => route('booking.resend'),
            'confirmUrl' => route('booking.confirm'),
        ]]);
    }
}
