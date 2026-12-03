<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Staff\Catalog\CatalogFailureMessages;
use App\Models\Booking;
use App\Models\SessionResultReview;
use App\Services\Sessions\SessionResultRefused;
use App\Services\Sessions\SessionResults;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;
use RuntimeException;

/**
 * The administrator and session results (SR-4 to SR-6). The booking page shows the
 * operational state only; the content is reached through a documented access whose
 * answer is rendered once, never cached and never put in the session.
 */
class SessionResultAdminController extends Controller
{
    public function __construct(private readonly SessionResults $results) {}

    /**
     * Open reviews and correction requests of one kind of booking, oldest first. The
     * list carries the operational state only, never a reason, a note or a proposal.
     */
    public function pending(Request $request): View
    {
        $demo = $request->query('kind') === 'demo';

        return view('staff.bookings.reviews', [
            'demo' => $demo,
            'reviews' => SessionResultReview::query()->where('status', 'open')
                ->whereHas('booking', fn ($query) => $query->where('is_demo', $demo))
                ->with(['booking:id,reference,service_id,starts_at,reserved_provider_id', 'booking.service:id,name', 'booking.provider.user:id,name'])
                ->oldest('id')->get(['id', 'booking_id', 'kind', 'base_version', 'status', 'proposed_outcome', 'created_at']),
        ]);
    }

    public function view(Request $request, Booking $booking): Response|RedirectResponse
    {
        try {
            $history = $this->results->viewAsAdministrator($request->user(), $booking->id, $request->input('why'));
        } catch (SessionResultRefused $refused) {
            return back()->withErrors(['result' => $refused->reason === 'input' ? 'اكتب سبب الاطلاع، بحد أقصى 1000 حرف.' : $refused->getMessage()]);
        }
        $booking->load(['service:id,name', 'provider.user:id,name']);

        return response(view('staff.bookings.results', ['booking' => $booking] + $history))
            ->header('Cache-Control', 'no-store, private')->header('Pragma', 'no-cache');
    }

    public function openReview(Request $request, Booking $booking): RedirectResponse
    {
        return $this->attempt($booking, 'فُتحت مراجعة النتيجة. تظهر للمستفيد «قيد المراجعة».', 'اكتب سبب فتح المراجعة، بحد أقصى 1000 حرف.',
            fn () => $this->results->openReview($request->user(), $booking->id, $request->input('why')));
    }

    public function approve(Request $request, Booking $booking, SessionResultReview $review): RedirectResponse
    {
        abort_unless($review->booking_id === $booking->id, 404);

        return $this->attempt($booking, 'اعتُمد التصحيح نسخةً جديدة، وبقيت النسخ السابقة محفوظة.', 'اكتب سبب القرار، بحد أقصى 1000 حرف.',
            fn () => $this->results->approve($request->user(), $review->id, $request->input('why')));
    }

    public function reject(Request $request, Booking $booking, SessionResultReview $review): RedirectResponse
    {
        abort_unless($review->booking_id === $booking->id, 404);

        return $this->attempt($booking, 'سُجل القرار دون تغيير النتيجة.', 'اكتب سبب القرار، بحد أقصى 1000 حرف.',
            fn () => $this->results->reject($request->user(), $review->id, $request->input('why')));
    }

    /**
     * @param  Closure(): mixed  $operation
     */
    private function attempt(Booking $booking, string $status, string $inputMessage, Closure $operation): RedirectResponse
    {
        try {
            $operation();

            return redirect()->route('staff.bookings.show', $booking)->with('status', $status);
        } catch (SessionResultRefused $refused) {
            // Back to the booking page, which holds no content; nothing typed is flashed.
            return redirect()->route('staff.bookings.show', $booking)->withErrors(['result' => $refused->reason === 'input' ? $inputMessage : $refused->getMessage()]);
        } catch (RuntimeException $failure) {
            if ($failure::class !== RuntimeException::class) {
                throw $failure;
            }

            return redirect()->route('staff.bookings.show', $booking)->withErrors(['result' => CatalogFailureMessages::SAVE_FAILED]);
        }
    }
}
