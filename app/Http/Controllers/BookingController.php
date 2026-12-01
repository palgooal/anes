<?php

namespace App\Http\Controllers;

use App\Http\Requests\StartBookingRequest;
use App\Models\Booking;
use App\Models\Service;
use App\Services\Availability\AvailabilityRefused;
use App\Services\Availability\BusinessTime;
use App\Services\Booking\BookingRefused;
use App\Services\Booking\BookingService;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * The website's booking journey: a thin JSON layer over BookingService, which holds
 * every rule. The journey token, the hold and its phone live in the server session
 * only, so a request can never name somebody else's hold (BKE-FR-24).
 */
class BookingController extends Controller
{
    private const RESEND_SECONDS = 60;

    public function __construct(private BookingService $booking, private BusinessTime $time) {}

    public function slots(Request $request): JsonResponse
    {
        $data = $request->validate(['service' => ['required', 'integer', 'min:1']]);

        return $this->respond(function () use ($request, $data) {
            if ($this->booking->openMode() === null) {
                throw new BookingRefused('closed');
            }
            // A confirmed journey has ended: choosing a slot again starts another one. A
            // repeated start cannot, so it never opens a second booking on its own.
            if ($request->session()->get('booking.confirmed')) {
                $request->session()->forget('booking');
            }
            $today = $this->time->today();
            $last = CarbonImmutable::parse($today)->addDays((int) config('anis_booking.horizon_days'))->format('Y-m-d');

            return ['slots' => $this->booking->availableSlots(
                (int) $data['service'], $today, $last, journey: $request->session()->get('booking.journey'),
            )];
        });
    }

    public function start(StartBookingRequest $request): JsonResponse
    {
        return $this->respond(function () use ($request) {
            $session = $request->session();
            if (! $session->has('booking.journey')) {
                $session->put('booking.journey', Str::random(64));
            }
            $hold = $this->booking->hold(
                (int) $request->validated('service_id'),
                CarbonImmutable::parse($request->validated('starts_at')),
                $request->beneficiary(),
                $session->get('booking.journey'),
                $session->get('booking.id'),
            );
            $session->put('booking.id', $hold->id);
            $session->put('booking.phone', $hold->phone);

            // The slot is held from here on. A code refused (too soon, or not sent) does
            // not lose it: the beneficiary may use the last code or ask for another.
            return $this->sendCode($request) + [
                'seconds_left' => max(0, (int) ceil(CarbonImmutable::now('UTC')->diffInSeconds($hold->hold_expires_at))),
                'booking' => $this->present($hold),
            ];
        });
    }

    public function resend(Request $request): JsonResponse
    {
        return $this->respond(fn () => $this->sendCode($request));
    }

    public function confirm(Request $request): JsonResponse
    {
        $code = $request->input('code');

        return $this->respond(function () use ($request, $code) {
            [$id, $phone, $journey] = $this->journey($request);
            $booking = $this->booking->verifyAndConfirm($id, $phone, $journey, is_string($code) ? $code : '');
            if ($booking === null) {
                return response()->json(['reason' => 'code', 'message' => 'الرمز غير صحيح أو انتهت صلاحيته.'], 422);
            }
            $request->session()->put('booking.confirmed', true);

            return ['booking' => $this->present($booking)];
        });
    }

    /**
     * @return array{code_sent: bool, notice: ?string, resend_in: int}
     */
    private function sendCode(Request $request): array
    {
        [$id, $phone, $journey] = $this->journey($request);
        $notice = null;

        try {
            $this->booking->sendCode($id, $phone, $journey);
        } catch (BookingRefused $refusal) {
            if (! in_array($refusal->reason, ['throttle', 'send'], true)) {
                throw $refusal;
            }
            $notice = $refusal->reason === 'throttle'
                ? 'لم يُرسل رمز جديد. استخدم آخر رمز وصلك لهذا الموعد، أو انتظر قليلًا ثم اطلب رمزًا جديدًا.'
                : $refusal->getMessage();
        }

        return ['code_sent' => $notice === null, 'notice' => $notice, 'resend_in' => self::RESEND_SECONDS];
    }

    /** @return array{0: int, 1: string, 2: string} */
    private function journey(Request $request): array
    {
        $session = $request->session();
        if (! $session->has(['booking.id', 'booking.phone', 'booking.journey'])) {
            throw new BookingRefused('journey');
        }

        return [$session->get('booking.id'), $session->get('booking.phone'), $session->get('booking.journey')];
    }

    /**
     * The only booking fields that leave the server.
     *
     * @return array{reference: ?string, service: ?string, local_start: string, method: string}
     */
    private function present(Booking $booking): array
    {
        return [
            'reference' => $booking->reference,
            'service' => Service::query()->whereKey($booking->service_id)->value('name'),
            'local_start' => $booking->starts_at->setTimezone($this->time->zone())->format('Y-m-d H:i'),
            'method' => $booking->delivery_method->label(),
        ];
    }

    /**
     * @param  Closure(): (array<string, mixed>|JsonResponse)  $operation
     */
    private function respond(Closure $operation): JsonResponse
    {
        try {
            $result = $operation();

            return ($result instanceof JsonResponse ? $result : response()->json($result))->header('Cache-Control', 'no-store, private');
        } catch (BookingRefused $refusal) {
            return response()->json(['reason' => $refusal->reason, 'message' => $refusal->getMessage()], match ($refusal->reason) {
                'closed' => 403,
                'input' => 422,
                'throttle' => 429,
                'settings', 'send' => 503,
                default => 409,
            });
        } catch (AvailabilityRefused $refusal) {
            Log::error('Booking request refused by the availability settings.', ['errors' => $refusal->errors]);
        } catch (Throwable $failure) {
            // Only the class: messages can embed beneficiary values or SQL bindings.
            Log::error('Booking request failed.', ['exception' => $failure::class]);
        }

        return response()->json(['reason' => 'unavailable', 'message' => 'تعذّر إكمال الطلب الآن. حاول مجددًا بعد قليل.'], 503);
    }
}
