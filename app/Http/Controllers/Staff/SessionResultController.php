<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Staff\Catalog\CatalogFailureMessages;
use App\Models\Booking;
use App\Services\Sessions\SessionResultRefused;
use App\Services\Sessions\SessionResults;
use App\SessionOutcome;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use RuntimeException;

/**
 * A provider's session results (SR-1, SR-3, SR-5). Input is checked here for messages and
 * again by SessionResults under lock. A failed form is never flashed back: no reason or
 * note is kept in the session. Pages with content are never cached.
 */
class SessionResultController extends Controller
{
    public function __construct(private readonly SessionResults $results) {}

    /** The provider's own sessions that have started, of the current kind. */
    public function index(Request $request): View
    {
        $demo = config('anis_booking.mode') === 'demo';

        return view('staff.sessions.index', [
            'demo' => $demo,
            'bookings' => Booking::query()->assignedTo($request->user())->where('is_demo', $demo)
                ->where('starts_at', '<=', CarbonImmutable::now('UTC'))
                ->select(['id', 'reference', 'service_id', 'starts_at', 'ends_at', 'status', 'delivery_method', 'is_demo', 'reserved_provider_id', 'assigned_at'])
                ->with(['service:id,name', 'currentResult:id,booking_id,version,outcome,recorded_by', 'openReview:id,booking_id,kind,status,proposed_outcome'])
                ->orderByDesc('starts_at')->paginate(30),
        ]);
    }

    /** The record form, or the author's own content. Anyone else gets nothing. */
    public function show(Request $request, Booking $booking): Response
    {
        $user = $request->user();
        $booking->load('service:id,name');

        if ($this->results->isAuthor($booking, $user)) {
            return $this->private(view('staff.sessions.show', ['booking' => $booking, 'record' => false] + $this->results->viewAsAuthor($user, $booking)));
        }
        abort_unless($this->results->canRecord($user, $booking), 404);

        return $this->private(view('staff.sessions.show', ['booking' => $booking, 'record' => true, 'results' => collect(), 'reviews' => collect()]));
    }

    public function store(Request $request, Booking $booking): RedirectResponse
    {
        $validator = Validator::make($request->only(['outcome', 'reason', 'note']), $this->rules(), $this->messages());
        if ($validator->fails()) {
            return back()->withErrors($validator);
        }

        return $this->attempt($booking, 'سُجلت نتيجة الجلسة.', fn () => $this->results->record(
            $request->user(), $booking->id, SessionOutcome::from($request->input('outcome')), $request->input('reason'), $request->input('note'),
        ));
    }

    public function correction(Request $request, Booking $booking): RedirectResponse
    {
        $validator = Validator::make($request->only(['outcome', 'reason', 'note', 'why']), $this->rules() + [
            'why' => ['required', 'string', 'max:'.SessionResults::REASON_MAX],
        ], $this->messages() + ['why.*' => 'اكتب سبب طلب التصحيح، بحد أقصى 1000 حرف.']);
        if ($validator->fails()) {
            return back()->withErrors($validator);
        }

        return $this->attempt($booking, 'أُرسل طلب التصحيح إلى الإدارة.', fn () => $this->results->requestCorrection(
            $request->user(), $booking->id, SessionOutcome::from($request->input('outcome')),
            $request->input('reason'), $request->input('note'), $request->input('why'),
        ));
    }

    /**
     * @return array<string, mixed>
     */
    private function rules(): array
    {
        return [
            'outcome' => ['required', Rule::enum(SessionOutcome::class)],
            'reason' => ['nullable', 'string', 'max:'.SessionResults::REASON_MAX, Rule::requiredIf(fn () => SessionOutcome::tryFrom((string) request('outcome'))?->needsReason() ?? false)],
            'note' => ['nullable', 'string', 'max:'.SessionResults::NOTE_MAX],
        ];
    }

    /**
     * @return array<string, string>
     */
    private function messages(): array
    {
        return [
            'outcome.*' => 'اختر حالة الجلسة.',
            'reason.*' => 'اكتب السبب، وهو مطلوب إذا لم تكتمل الجلسة أو لم تنعقد، بحد أقصى 1000 حرف.',
            'note.*' => 'الملاحظة بحد أقصى 5000 حرف.',
        ];
    }

    /**
     * @param  Closure(): mixed  $operation
     */
    private function attempt(Booking $booking, string $status, Closure $operation): RedirectResponse
    {
        try {
            $operation();

            return redirect()->route('staff.sessions.show', $booking)->with('status', $status);
        } catch (SessionResultRefused $refused) {
            return back()->withErrors(['result' => $refused->getMessage()]);
        } catch (RuntimeException $failure) {
            if ($failure::class !== RuntimeException::class) {
                throw $failure;
            }

            return back()->withErrors(['result' => CatalogFailureMessages::SAVE_FAILED]);
        }
    }

    /** Content of a session is never kept by the browser or a proxy (SR controls). */
    private function private(View $view): Response
    {
        return response($view)->header('Cache-Control', 'no-store, private')->header('Pragma', 'no-cache');
    }
}
