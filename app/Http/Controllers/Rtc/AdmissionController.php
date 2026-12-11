<?php

namespace App\Http\Controllers\Rtc;

use App\Http\Controllers\Controller;
use App\Services\Rtc\RtcAdmission;
use App\Services\Rtc\RtcAdmissionExchange;
use App\Services\Rtc\RtcHosts;
use App\Services\Rtc\RtcRefused;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\Cookie;

/**
 * The signalling host's side of admission (CT-01; ANIS-RTC-005 8.2; CONTRACTS 3.5). These routes run
 * without the session, CSRF and cookie-encryption middleware: the signalling host never receives the
 * ANIS session cookie, and the admission cookie is a random value stored only as a hash.
 *
 * - exchange: POST from the ANIS origin only (CORS for that one origin, with credentials, never a
 *   wildcard), JSON body only, so the browser sends a preflight first. The answer sets a host-only
 *   cookie: Secure, HttpOnly, SameSite=Strict, Path=/rtc, no Domain attribute (CT-01-C07 to C09).
 * - admit: the reverse proxy's forward_auth, loopback only; an empty 200, 401 or 403. A 200 carries
 *   the connect-only substitute token in X-Anis-Rtc-Token for the proxy to use (R7-A1).
 */
class AdmissionController extends Controller
{
    public function preflight(Request $request, RtcHosts $hosts): Response
    {
        if (! $this->fromAnis($request, $hosts)) {
            return $this->noStore(response('', 403));
        }

        return $this->cors(response('', 204), $hosts)
            ->header('Access-Control-Allow-Methods', 'POST')
            ->header('Access-Control-Allow-Headers', 'Content-Type')
            ->header('Access-Control-Max-Age', '600');
    }

    public function exchange(Request $request, RtcHosts $hosts, RtcAdmissionExchange $exchange): JsonResponse
    {
        if (! $this->fromAnis($request, $hosts) || ! $request->isJson()) {
            return $this->noStore(response()->json(['error' => 'forbidden_origin'], 403));
        }
        try {
            $issued = $exchange->exchange($request->json('join_id'), $request->json('code'), $request->json('proof'));
        } catch (RtcRefused $refused) {
            return $this->cors($this->noStore(response()->json(['error' => $refused->reason], $refused->status())), $hosts);
        }
        $cookie = Cookie::create(RtcAdmission::COOKIE, $issued['cookie'], CarbonImmutable::now('UTC')->getTimestamp() + $issued['max_age'], '/rtc', null, true, true, true, Cookie::SAMESITE_STRICT);

        return $this->cors($this->noStore(response()->json(['admitted' => true])), $hosts)->withCookie($cookie);
    }

    public function admit(Request $request, RtcAdmission $admission): Response
    {
        if (! in_array($request->server('REMOTE_ADDR'), ['127.0.0.1', '::1'], true)) {
            abort(404);
        }
        $decision = $admission->decide($request);
        $refusal = $decision['refusal'];
        if ($refusal === 'disabled') {
            abort(404);
        }
        $status = match ($refusal) {
            null => 200,
            'token_missing', 'token_invalid', 'admission_cookie_missing', 'admission_unknown' => 401,
            default => 403,
        };
        $response = $this->noStore(response('', $status));
        if ($refusal === null && $decision['token'] !== null) {
            // Read by the reverse proxy only (R7-A1); it never reaches the client.
            $response->headers->set(RtcAdmission::TOKEN_HEADER, $decision['token']);
        }

        return $response;
    }

    /** The exact ANIS origin on the signalling host (CT-01-C09); otherwise nothing is answered. */
    private function fromAnis(Request $request, RtcHosts $hosts): bool
    {
        if (! config('anis_rtc.enabled') || ! $hosts->configured() || $request->getHost() !== $hosts->rtc()) {
            abort(404);
        }
        $origin = $request->headers->get('Origin');

        return is_string($origin) && hash_equals($hosts->anisOrigin(), $origin);
    }

    /**
     * @template T of \Symfony\Component\HttpFoundation\Response
     *
     * @param  T  $response
     * @return T
     */
    private function cors($response, RtcHosts $hosts)
    {
        $response->headers->set('Access-Control-Allow-Origin', $hosts->anisOrigin());
        $response->headers->set('Access-Control-Allow-Credentials', 'true');
        $response->headers->set('Vary', 'Origin');

        return $response;
    }

    /**
     * @template T of \Symfony\Component\HttpFoundation\Response
     *
     * @param  T  $response
     * @return T
     */
    private function noStore($response)
    {
        $response->headers->set('Cache-Control', 'no-store, private');
        $response->headers->set('Pragma', 'no-cache');

        return $response;
    }
}
