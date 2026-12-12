<?php

namespace App\Http\Controllers;

use App\AccountStatus;
use App\Models\Booking;
use App\Models\User;
use App\ResolvedMeetingChannel;
use App\Services\Availability\BusinessTime;
use App\Services\Booking\BookingService;
use App\Services\Rtc\RtcChannel;
use App\UserRole;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * The first page after signing in. One view serves every role, and each role is given
 * only its own data: totals for an administrator, the bookings assigned to a provider,
 * and the bookings a beneficiary has proven (SEC-02).
 */
class DashboardController extends Controller
{
    private const UPCOMING = 50;

    private const PAST = 20;

    public function __construct(private readonly BookingService $bookings, private readonly BusinessTime $time, private readonly RtcChannel $channels) {}

    /**
     * /dashboard: send the user to their own page.
     */
    public function redirect(Request $request): RedirectResponse
    {
        return redirect()->route($request->user()->role->isBeneficiary() ? 'portal' : 'staff.dashboard');
    }

    /** Upcoming sessions carry their meeting link, so the page is never cached (owner control 5). */
    public function show(Request $request): Response
    {
        $user = $request->user();

        return response(view('dashboard', match (true) {
            $user->role->isBeneficiary() => $this->beneficiary($user),
            $user->can('manage-bookings') => $this->administrator($user),
            $user->role->canProvideServices() => ['panel' => 'provider', 'kinds' => $this->kinds(fn (bool $demo) => $this->assigned($user, $demo))],
            default => ['panel' => 'none'],
        }))->header('Cache-Control', 'no-store, private')->header('Pragma', 'no-cache');
    }

    /**
     * Real bookings always; demo ones in demo mode only, and never in the same list or
     * total (BKE-FR-28).
     *
     * @template T
     *
     * @param  callable(bool): T  $data
     * @return array<string, T>
     */
    private function kinds(callable $data): array
    {
        return ['real' => $data(false)] + (config('anis_booking.mode') === 'demo' ? ['demo' => $data(true)] : []);
    }

    /**
     * @return array<string, mixed>
     */
    private function administrator(User $user): array
    {
        $now = CarbonImmutable::now('UTC');
        $today = $this->time->today();
        $staff = User::staff()->where('status', AccountStatus::Active)->selectRaw('role, count(*) as total')->groupBy('role')->pluck('total', 'role');

        return [
            'panel' => 'admin',
            'kinds' => $this->kinds(function (bool $demo) use ($now, $today) {
                $bookings = fn (): Builder => Booking::query()->where('is_demo', $demo);

                return [
                    'upcoming' => $bookings()->where('status', 'confirmed')->where('starts_at', '>', $now)->count(),
                    'today' => $bookings()->where('status', 'confirmed')
                        ->where('starts_at', '>=', $this->time->startOfLocalDay($today))->where('starts_at', '<', $this->time->endOfLocalDay($today))->count(),
                    'assign' => $bookings()->awaitingAssignment($now)->count(),
                    'attention' => $bookings()->needsAttention($now)->count(),
                ];
            }),
            'team' => array_map(fn (UserRole $role) => ['role' => $role->value, 'label' => $role->label(), 'total' => (int) ($staff[$role->value] ?? 0)],
                array_values(array_filter(UserRole::cases(), fn (UserRole $role) => $role->isStaff()))),
            'pendingCount' => $user->can('manage-team') ? User::staff()->where('status', AccountStatus::Pending)->count() : 0,
        ];
    }

    /**
     * Only the columns the page shows are read: no beneficiary field leaves the database
     * (BKE-FR-25, SEC-02-D1).
     *
     * The meeting channel of each upcoming booking is resolved from the loaded rows: one
     * withExists for the external link, no query per booking (RTC-07 F4).
     *
     * @return array{upcomingCount: int, todayCount: int, completedCount: int, upcoming: Collection<int, Booking>, past: Collection<int, Booking>, meetingChannels: array<int, ResolvedMeetingChannel>}
     */
    private function assigned(User $user, bool $demo): array
    {
        $now = CarbonImmutable::now('UTC');
        $today = $this->time->today();
        $bookings = fn (): Builder => Booking::query()->assignedTo($user)->where('is_demo', $demo);
        $rows = fn (Builder $query): Builder => $query->select(['id', 'reference', 'service_id', 'starts_at', 'ends_at', 'status', 'delivery_method', 'is_demo'])->with(['service:id,name', 'latestRtcSession']);
        // F-02: a meeting switched to the external link after an accepted extension is current until its effective end.
        $current = fn (Builder $query) => $query->where('status', 'confirmed')->meetingNotOver($now);

        $upcoming = $this->withJoinLinks($user, $rows($bookings()->tap($current))->addSelect('reserved_provider_id')->withExists('meetingLink')->orderBy('starts_at')->limit(self::UPCOMING)->get());

        return [
            'upcomingCount' => $bookings()->tap($current)->count(),
            'todayCount' => $bookings()->where('status', 'confirmed')
                ->where('starts_at', '>=', $this->time->startOfLocalDay($today))->where('starts_at', '<', $this->time->endOfLocalDay($today))->count(),
            'completedCount' => $bookings()->where('status', 'completed')->count(),
            // The join link of the provider's own upcoming sessions (owner control 1).
            'upcoming' => $upcoming,
            'meetingChannels' => $this->channels->forList($upcoming),
            'past' => $rows($bookings()->where(fn ($q) => $q->where('status', '<>', 'confirmed')->orWhereNot(fn ($q) => $q->meetingNotOver($now))))
                ->orderByDesc('starts_at')->limit(self::PAST)->get(),
        ];
    }

    /**
     * The join link reaches a provider only while they may still serve the booking (owner
     * control 3, review finding M-1): an active account with a provider role that is still
     * eligible for the booking's service. Without it the link is not even read. The booking
     * stays listed, the stored link is kept, and the administrator decides (BKE-FR-19).
     *
     * @param  Collection<int, Booking>  $upcoming
     * @return Collection<int, Booking>
     */
    private function withJoinLinks(User $user, Collection $upcoming): Collection
    {
        if (! $user->isActive() || ! $user->role->canProvideServices() || $upcoming->isEmpty()) {
            return $upcoming;
        }
        $eligible = DB::table('service_eligibilities')->whereIn('service_provider_id', $upcoming->pluck('reserved_provider_id')->unique()->all())
            ->get(['service_id', 'service_provider_id'])->map(fn (object $row): string => $row->service_id.':'.$row->service_provider_id);
        $upcoming->filter(fn (Booking $booking): bool => $eligible->contains($booking->service_id.':'.$booking->reserved_provider_id))
            ->load('meetingLink:id,booking_id,url');

        return $upcoming;
    }

    /**
     * A companion sees their own proven bookings only: nothing of the patient's is read
     * before an approved authorisation exists (F2, SEC-02-D5).
     *
     * @return array<string, mixed>
     */
    private function beneficiary(User $user): array
    {
        $owned = $this->bookings->ownedBy($user);
        $upcoming = $owned->filter(fn (Booking $booking) => $booking->status === 'confirmed' && $booking->meetingEndsAt()->isFuture())->sortBy('starts_at')->values();

        return ['panel' => 'beneficiary', 'upcoming' => $upcoming, 'ownedCount' => $owned->count(), 'meetingChannels' => $this->channels->forList($upcoming)];
    }
}
