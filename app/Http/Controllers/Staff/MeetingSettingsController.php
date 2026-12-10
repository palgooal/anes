<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Http\Requests\Staff\UpdateMeetingSettingsRequest;
use App\Services\Rtc\RtcChannelSetting;
use App\Services\Rtc\RtcSettingRefused;
use Illuminate\Http\JsonResponse;

/**
 * R12: the central default meeting channel (ANIS-RTC-005-CONTRACTS 3.7, N-01, C-01). JSON
 * only; the settings card itself is RTC-07. The technical switch is shown, never changed,
 * and no key, secret or server address is ever returned (N-01-C08).
 */
class MeetingSettingsController extends Controller
{
    public function __construct(private RtcChannelSetting $setting) {}

    public function show(): JsonResponse
    {
        $state = $this->setting->state();
        if ($state['default_channel'] === null) {
            $state['error'] = 'setting_unavailable';
        }

        return $this->json($state);
    }

    public function update(UpdateMeetingSettingsRequest $request): JsonResponse
    {
        try {
            $result = $this->setting->change($request->user(), $request->channel(), $request->expectedCurrent(), $request->validated('reason'));
        } catch (RtcSettingRefused $refused) {
            $body = ['error' => $refused->reason, 'message' => $refused->getMessage()];
            if ($refused->reason === 'stale') {
                $body['default_channel'] = $refused->current;
            }

            return $this->json($body, match ($refused->reason) {
                'stale' => 409,
                'setting_unavailable' => 503,
                default => 403,
            });
        }

        return $this->json(array_filter($result, fn ($value) => $value !== null));
    }

    /**
     * @param  array<string, mixed>  $body
     */
    private function json(array $body, int $status = 200): JsonResponse
    {
        return response()->json($body + ['server_time' => now('UTC')->format('Y-m-d\TH:i:s.v\Z')], $status);
    }
}
