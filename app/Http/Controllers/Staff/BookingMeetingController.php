<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Services\Booking\BookingRefused;
use App\Services\Rtc\RtcFallback;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The administrator's meeting card of a booking (ANIS-RTC-005-CONTRACTS R9, R10, R11): JSON, behind
 * the staff bookings group (manage-bookings), and every write re-checks the administrator under lock.
 * These routes stay reachable while RTC_ENABLED is false: the administrator decides per booking then
 * (ANIS-RTC-005 6.4). Nothing here carries media, an identity or a token.
 */
class BookingMeetingController extends Controller
{
    public function __construct(private readonly RtcFallback $fallback) {}

    /** R11. */
    public function show(Booking $booking): JsonResponse
    {
        return $this->noStore(response()->json($this->fallback->adminState($booking)));
    }

    /** R9 (RTC-FR-11): { "reason": "<text>" }. */
    public function end(Request $request, Booking $booking): JsonResponse
    {
        return $this->answer(fn () => $this->fallback->endMeeting($request->user(), $booking->id, $request->input('reason')));
    }

    /** R10 (N-04): { "reason": "<text>", "confirm_permanent": true }. */
    public function switchToLink(Request $request, Booking $booking): JsonResponse
    {
        return $this->answer(function () use ($request, $booking) {
            $result = $this->fallback->switchToLink($request->user(), $booking->id, $request->input('reason'), $request->boolean('confirm_permanent'));

            return [$result, $result['verified'] ? 200 : 202];
        });
    }

    private function answer(Closure $operation): JsonResponse
    {
        try {
            $result = $operation();
            [$body, $status] = array_is_list($result) ? $result : [$result, 200];
            $response = response()->json($body + ['server_time' => CarbonImmutable::now('UTC')->format('Y-m-d\TH:i:s.v\Z')], $status);
        } catch (BookingRefused $refused) {
            $status = match ($refused->reason) {
                'confirm_permanent', 'reason' => 422,
                'forbidden' => 403,
                default => 409,
            };
            $response = response()->json(['error' => $refused->reason, 'message' => $refused->getMessage()], $status);
        }

        return $this->noStore($response);
    }

    private function noStore(JsonResponse $response): JsonResponse
    {
        return $response->header('Cache-Control', 'no-store, private')->header('Pragma', 'no-cache');
    }
}
