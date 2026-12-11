<?php

namespace App\Http\Controllers\Rtc;

use App\Http\Controllers\Controller;
use App\Services\Rtc\RtcWebhook;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

use function Illuminate\Support\defer;

/**
 * R8, the media server's webhooks (CONTRACTS 4). Loopback only: the reverse proxy does not route it
 * publicly. Runs without the session, CSRF and cookie middleware. The answer comes at once; the
 * follow-up (a sweep or a verified close) runs after the response.
 */
class WebhookController extends Controller
{
    public function __invoke(Request $request, RtcWebhook $webhook): JsonResponse
    {
        if (! config('anis_rtc.enabled') || ! $this->fromLocalMediaServer($request)) {
            abort(404);
        }
        $received = $webhook->receive((string) $request->header('Authorization', ''), $request->getContent());
        if ($received['follow_up'] !== null) {
            defer($received['follow_up']);
        }

        return match ($received['outcome']) {
            'invalid' => response()->json(['ok' => false], 401),
            'malformed' => response()->json(['ok' => false], 422),
            default => response()->json(['ok' => true]),
        };
    }

    /**
     * The media server posts from the same host. A loopback peer is not enough on its own: a local
     * reverse proxy forwarding a public request is a loopback peer too, so every forwarded address
     * must be loopback as well. The signature remains the protection that decides.
     */
    private function fromLocalMediaServer(Request $request): bool
    {
        $loopback = ['127.0.0.1', '::1'];
        $forwarded = array_filter(array_map('trim', explode(',', (string) $request->headers->get('X-Forwarded-For', ''))), fn (string $address) => $address !== '');

        return in_array($request->server('REMOTE_ADDR'), $loopback, true) && array_diff($forwarded, $loopback) === [];
    }
}
