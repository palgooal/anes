<?php

namespace App\Http\Controllers\Staff;

use App\AuditSubject;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Staff\Catalog\CatalogFailureMessages;
use App\Http\Requests\Staff\StoreStaffBookingRequest;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\Service;
use App\Models\ServiceProvider;
use App\PhoneNumber;
use App\Services\Availability\AvailabilityRefused;
use App\Services\Availability\AvailabilityService;
use App\Services\Availability\BusinessTime;
use App\Services\Booking\BookingAdmin;
use App\Services\Booking\BookingRefused;
use App\Services\Rtc\RtcChannel;
use App\Services\Rtc\RtcChannelSetting;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use RuntimeException;

/**
 * Administration: bookings. Only reads; every change goes through BookingAdmin, which
 * checks the input and the permission again under lock. Demo and real bookings are
 * never listed together (BKE-FR-28).
 */
class BookingAdminController extends Controller
{
    private const STATUSES = ['held', 'confirmed', 'cancelled', 'completed', 'no_show'];

    public function __construct(private readonly BookingAdmin $bookings, private readonly BusinessTime $time) {}

    public function index(Request $request): View
    {
        $now = CarbonImmutable::now('UTC');
        $demo = $request->query('kind') === 'demo';
        $status = in_array($request->query('status'), self::STATUSES, true) ? $request->query('status') : '';
        $needs = in_array($request->query('needs'), ['assign', 'attention', 'link'], true) ? $request->query('needs') : '';
        $service = filter_var($request->query('service'), FILTER_VALIDATE_INT) ?: null;
        $from = $this->date($request->query('from'));
        $to = $this->date($request->query('to'));
        // Kept in the session: a phone number must not reach a URL or an access log (BKE-FR-25).
        $search = $request->boolean('search') ? (string) $request->session()->get('bookings.search', '') : '';

        $base = fn () => Booking::query()->where('is_demo', $demo);

        $bookings = $base()->with(['service', 'provider.user', 'meetingLink:id,booking_id', 'latestRtcSession'])
            ->when($needs === 'assign', fn ($q) => $q->awaitingAssignment($now))
            ->when($needs === 'attention', fn ($q) => $q->needsAttention($now))
            ->when($needs === 'link', fn ($q) => $q->awaitingMeetingLink($now))
            ->when($status === 'held', fn ($q) => $q->where('status', 'held')->where('hold_expires_at', '>', $now), fn ($q) => $q->whereNotNull('reference'))
            ->when($status !== '' && $status !== 'held', fn ($q) => $q->where('status', $status))
            ->when($service, fn ($q) => $q->where('service_id', $service))
            ->when($from, fn ($q) => $q->where('starts_at', '>=', $this->time->startOfLocalDay($from)))
            ->when($to, fn ($q) => $q->where('starts_at', '<', $this->time->endOfLocalDay($to)))
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q->where('reference', strtoupper($search))
                ->when(PhoneNumber::normalize($search), fn ($q, $phone) => $q->orWhere('phone', $phone))))
            ->orderBy('starts_at', $needs !== '' || $status === 'held' ? 'asc' : 'desc')->orderBy('id')
            ->paginate(20)->withQueryString();

        return view('staff.bookings.index', [
            'bookings' => $bookings, 'demo' => $demo, 'status' => $status, 'needs' => $needs, 'service' => $service,
            'from' => $from, 'to' => $to, 'search' => $search,
            'services' => Service::query()->ordered()->get(['id', 'name']),
            'counts' => ['assign' => $base()->awaitingAssignment($now)->count(), 'attention' => $base()->needsAttention($now)->count(),
                'link' => $base()->awaitingMeetingLink($now)->count()],
        ]);
    }

    public function search(Request $request): RedirectResponse
    {
        $search = mb_substr(trim($request->string('q')->toString()), 0, 30);
        $request->session()->put('bookings.search', $search);

        return redirect()->route('staff.bookings.index', array_filter([
            'kind' => $request->input('kind') === 'demo' ? 'demo' : null, 'search' => $search !== '' ? 1 : null,
        ]));
    }

    /**
     * The page shows the meeting link, so it is never cached (owner control 5). The meeting
     * channel only chooses between the link card and the integrated-meeting card (RTC-07 F4);
     * BookingAdmin's LNK guard and R9 to R11 decide again on every write.
     */
    public function show(Request $request, Booking $booking, RtcChannel $channels): Response
    {
        // The session result: the operational state only, never its content (SR-4).
        $booking->load(['service', 'provider.user', 'currentResult:id,booking_id,version,outcome,recorded_by,created_at', 'currentResult.author:id,name',
            'openReview:id,booking_id,kind,status,proposed_outcome,created_at', 'meetingLink', 'latestRtcSession']);
        $now = CarbonImmutable::now('UTC');
        $open = $booking->status === 'confirmed' && $booking->starts_at > $now;
        $date = $this->date($request->query('date'));
        $slots = null;

        if ($open && $date) {
            try {
                $slots = $this->bookings->rescheduleSlots($booking, $date);
            } catch (AvailabilityRefused) {
                $slots = [];
            }
        }

        return response(view('staff.bookings.show', [
            'booking' => $booking, 'open' => $open, 'started' => $booking->status === 'confirmed' && ! $open,
            'late' => $this->bookings->isLate($booking), 'date' => $date, 'slots' => $slots, 'today' => $this->time->today(),
            'providers' => $open ? $this->bookings->assignableProviders($booking) : collect(),
            'attention' => Booking::query()->whereKey($booking->id)->needsAttention($now)->exists(),
            'history' => AuditLog::query()->with('actor')->where('subject_type', AuditSubject::Booking)->where('subject_id', $booking->id)->orderByDesc('id')->get(),
            'resultHistory' => AuditLog::query()->with('actor')->where('subject_type', AuditSubject::SessionResult)->where('subject_id', $booking->id)->orderByDesc('id')->get(),
            'names' => ServiceProvider::query()->with('user')->get()->mapWithKeys(fn (ServiceProvider $provider) => [$provider->id => $provider->user->name]),
            'time' => $this->time,
            'linkable' => $booking->acceptsMeetingLink() && $booking->is_demo === (config('anis_booking.mode') === 'demo'),
            'meetingChannel' => $channels->resolveLoaded($booking),
        ]))->header('Cache-Control', 'no-store, private')->header('Pragma', 'no-cache');
    }

    /**
     * The form of a booking the administrator enters (MB-D1 to D7). The slots are the
     * website's for the current mode: advisory, BookingAdmin decides again under lock.
     */
    public function create(Request $request): View
    {
        $gate = $this->bookings->gate();
        $service = filter_var($request->query('service'), FILTER_VALIDATE_INT) ?: null;
        $date = $this->date($request->query('date'));
        $slots = null;

        if ($gate['open'] && $service && $date) {
            try {
                $slots = $this->bookings->availableSlots($service, $date, $date);
            } catch (AvailabilityRefused) {
                $slots = [];
            }
        }

        return view('staff.bookings.create', [
            'gate' => $gate, 'service' => $service, 'date' => $date, 'slots' => $slots, 'today' => $this->time->today(),
            'services' => Service::query()->active()->ordered()->get(['id', 'name', 'duration_minutes']),
        ]);
    }

    public function store(StoreStaffBookingRequest $request): RedirectResponse
    {
        return $this->attempt('أُنشئ الحجز وأُكّد. أسند المرشد الآن.', fn () => $this->bookings->createForBeneficiary(
            $request->user(), (int) $request->validated('service_id'), CarbonImmutable::parse($request->validated('starts_at')),
            $request->beneficiary(), $request->boolean('attested'),
        ));
    }

    public function assign(Request $request, Booking $booking): RedirectResponse
    {
        return $this->attempt('حُفظ إسناد الحجز.', fn () => $this->bookings->assign($request->user(), $booking->id, $request->integer('provider')));
    }

    public function reschedule(Request $request, Booking $booking): RedirectResponse
    {
        return $this->attempt('حُدد الموعد الجديد. أبلغ المستفيد به.', fn () => $this->bookings->reschedule(
            $request->user(), $booking->id, $this->instant($request->input('starts_at')),
            $request->boolean('keep'), $request->boolean('exception'), $request->string('reason')->toString(),
        ));
    }

    public function cancel(Request $request, Booking $booking): RedirectResponse
    {
        return $this->attempt('أُلغي الحجز. أبلغ المستفيد بذلك.', fn () => $this->bookings->cancel(
            $request->user(), $booking->id, $request->string('reason')->toString(), $request->boolean('exception'),
        ));
    }

    public function close(Request $request, Booking $booking): RedirectResponse
    {
        $result = $request->input('result');
        abort_unless(in_array($result, ['completed', 'no_show'], true), 422);

        return $this->attempt('سُجلت نتيجة الجلسة.', fn () => $this->bookings->close($request->user(), $booking->id, $result === 'completed'));
    }

    public function resend(Request $request, Booking $booking): RedirectResponse
    {
        return $this->attempt('سُجلت محاولة إرسال التأكيد، ونتيجتها في «إشعار التأكيد».', fn () => $this->bookings->resendConfirmation($request->user(), $booking->id));
    }

    public function reminded(Request $request, Booking $booking): RedirectResponse
    {
        return $this->attempt('سُجل التذكير.', fn () => $this->bookings->markReminded($request->user(), $booking->id),
            redirect()->route('staff.bookings.reminders', $booking->is_demo ? ['kind' => 'demo'] : []));
    }

    /** The link is never flashed back on failure (owner control 5). */
    public function setMeetingLink(Request $request, Booking $booking): RedirectResponse
    {
        return $this->attempt('حُفظ رابط الجلسة. أبلغ المستفيد عبر واتساب بأن الرابط جاهز في حسابه، دون إرسال الرابط نفسه.',
            fn () => $this->bookings->setMeetingLink($request->user(), $booking->id, $request->input('meeting_url')), keepInput: false);
    }

    public function removeMeetingLink(Request $request, Booking $booking): RedirectResponse
    {
        return $this->attempt('أُزيل رابط الجلسة من النظام. لا يُلغي ذلك صلاحيته لدى مزود الاجتماع.',
            fn () => $this->bookings->removeMeetingLink($request->user(), $booking->id));
    }

    public function reminders(Request $request): View
    {
        $demo = $request->query('kind') === 'demo';
        $date = $this->bookings->tomorrow();

        return view('staff.bookings.reminders', [
            'demo' => $demo, 'date' => $date,
            'bookings' => Booking::query()->with(['service', 'provider.user'])->where('is_demo', $demo)->where('status', 'confirmed')
                ->where('starts_at', '>=', $this->time->startOfLocalDay($date))->where('starts_at', '<', $this->time->endOfLocalDay($date))
                ->orderBy('starts_at')->get(),
        ]);
    }

    public function readiness(AvailabilityService $availability, RtcChannelSetting $meetingChannel): View
    {
        try {
            $availability->validateSlotSettings();
            $minutes = config('anis_booking.hold_minutes');
            $settings = is_int($minutes) && $minutes >= 1 && $minutes <= 30;
        } catch (AvailabilityRefused) {
            $settings = false;
        }

        return view('staff.bookings.readiness', [
            'gate' => $this->bookings->gate(),
            // The meeting-settings card shows its history in the business time zone (RTC-07 F4).
            'timeZone' => $this->time->zone()->getName(),
            'checks' => [
                'إعدادات المواعيد والمهل ضمن المدى المسموح' => $settings,
                'صفوف الأقفال موجودة في قاعدة البيانات' => DB::table('operation_locks')->where('name', 'closures')->exists()
                    && DB::table('catalog_locks')->where('name', 'services')->exists(),
                'خدمة مفعّلة واحدة على الأقل' => Service::query()->active()->exists(),
                'قالب إشعار التأكيد محدد' => (string) config('anis_booking.confirmation_template') !== '',
            ] + $this->meetingChannelChecks($meetingChannel),
        ]);
    }

    /**
     * While RTC_ENABLED is true: the central meeting-channel row exists and is valid, and it
     * matches the latest recorded change (ANIS-RTC-005-DATABASE 3.4, Threat T-26). Display only.
     *
     * @return array<string, bool>
     */
    private function meetingChannelChecks(RtcChannelSetting $meetingChannel): array
    {
        if (! $meetingChannel->enabled()) {
            return [];
        }
        $matches = $meetingChannel->matchesHistory();

        return [
            'إعداد وسيلة الاجتماع الافتراضية موجود وصالح' => $matches !== null,
            'إعداد وسيلة الاجتماع يطابق آخر تغيير مسجّل' => $matches === true,
        ];
    }

    /**
     * Run one BookingAdmin operation, then show the booking it returns, or $target. Without
     * $keepInput nothing typed is flashed back to the session.
     *
     * @param  Closure(): Booking  $operation
     */
    private function attempt(string $status, Closure $operation, ?RedirectResponse $target = null, bool $keepInput = true): RedirectResponse
    {
        try {
            $booking = $operation();

            return ($target ?? redirect()->route('staff.bookings.show', $booking))->with('status', $status);
        } catch (BookingRefused|AvailabilityRefused $refused) {
            $back = back()->withErrors(['booking' => $refused->getMessage()]);

            return $keepInput ? $back->withInput() : $back;
        } catch (RuntimeException $failure) {
            // BookingService already logged the database failure, without its values.
            if ($failure::class !== RuntimeException::class) {
                throw $failure;
            }
            $back = back()->withErrors(['booking' => CatalogFailureMessages::SAVE_FAILED]);

            return $keepInput ? $back->withInput() : $back;
        }
    }

    private function date(mixed $value): ?string
    {
        $date = is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value) ? CarbonImmutable::createFromFormat('!Y-m-d', $value) : null;

        return $date && $date->format('Y-m-d') === $value ? $value : null;
    }

    private function instant(mixed $value): CarbonImmutable
    {
        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:Z|\+00:00)$/D', $value)) {
            throw new BookingRefused('slot');
        }

        return CarbonImmutable::parse($value);
    }
}
