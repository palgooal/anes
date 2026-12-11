<?php

namespace App\Http\Controllers\Rtc;

use App\Http\Controllers\Controller;
use App\Services\Rtc\RtcActivation;
use App\Services\Rtc\RtcExtension;
use App\Services\Rtc\RtcJoin;
use App\Services\Rtc\RtcMeetingState;
use App\Services\Rtc\RtcPagePolicy;
use App\Services\Rtc\RtcRefused;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Vite;

/**
 * The meeting endpoints of a signed-in participant (ANIS-RTC-005-CONTRACTS R3, R4, R5): same-origin
 * JSON with the session cookie and CSRF token. Every answer is not cacheable. Each service derives the
 * caller's role again; an unknown or foreign booking or grant is a 404 (CONTRACTS 2).
 */
class MeetingController extends Controller
{
    /**
     * R1: the meeting page (RTC-07 F1). The participant's role is checked as R2 checks it. Not
     * cacheable, and served under its own Content-Security-Policy, whose nonce Vite puts on the
     * page's script tags.
     */
    public function page(Request $request, int $booking, RtcMeetingState $meeting, RtcPagePolicy $policy): Response
    {
        try {
            $state = $meeting->state($booking, $request->user());
        } catch (RtcRefused) {
            abort(404);
        }
        $nonce = Vite::useCspNonce();

        return response()->view('rtc.meeting', ['state' => $state, 'booking' => $booking])
            ->withHeaders($policy->headers($nonce))
            ->header('Cache-Control', 'no-store, private')->header('Pragma', 'no-cache')->header('Referrer-Policy', 'no-referrer');
    }

    /** R2. */
    public function state(Request $request, int $booking, RtcMeetingState $meeting): JsonResponse
    {
        return $this->answer(fn () => $meeting->state($booking, $request->user()));
    }

    /** R6. */
    public function leave(Request $request, int $booking, RtcMeetingState $meeting): JsonResponse
    {
        return $this->answer(fn () => $meeting->leave($booking, $request->user(), $request->session()->getId()));
    }

    public function join(Request $request, int $booking, RtcJoin $join): JsonResponse
    {
        return $this->answer(fn () => $join->join($booking, $request->user(), $request->session()->getId(),
            $request->input('mode'), (string) $request->input('proof')));
    }

    public function activate(Request $request, string $joinId, RtcActivation $activation): JsonResponse
    {
        return $this->answer(fn () => $activation->activate($joinId, $request->user(), $request->session()->getId(), $request->input('participant_sid')));
    }

    public function extend(Request $request, int $booking, RtcExtension $extension): JsonResponse
    {
        return $this->answer(fn () => $extension->extend($booking, $request->user(), $request->input('minutes'), $request->input('request_id')));
    }

    private function answer(Closure $operation): JsonResponse
    {
        try {
            $response = response()->json($operation());
        } catch (RtcRefused $refused) {
            $response = response()->json([
                'error' => $refused->reason, 'message' => $refused->getMessage(),
                'server_time' => CarbonImmutable::now('UTC')->format('Y-m-d\TH:i:s.v\Z'),
            ], $refused->status());
        }

        return $response->header('Cache-Control', 'no-store, private')->header('Pragma', 'no-cache');
    }
}
