<?php

namespace App\Http\Controllers;

use App\AccountStatus;
use App\Models\Booking;
use App\Models\User;
use App\Services\Availability\BusinessTime;
use App\Services\Booking\BookingService;
use App\UserRole;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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

    public function __construct(private readonly BookingService $bookings, private readonly BusinessTime $time) {}

    /**
     * /dashboard: send the user to their own page.
     */
    public function redirect(Request $request): RedirectResponse
    {
        return redirect()->route($request->user()->role->isBeneficiary() ? 'portal' : 'staff.dashboard');
    }

    public function show(Request $request): View
    {
        $user = $request->user();

        return view('dashboard', match (true) {
            $user->role->isBeneficiary() => $this->beneficiary($user),
            $user->can('manage-bookings') => $this->administrator($user),
            $user->role->canProvideServices() => ['panel' => 'provider', 'kinds' => $this->kinds(fn (bool $demo) => $this->assigned($user, $demo))],
            default => ['panel' => 'none'],
        });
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
     * @return array{upcomingCount: int, todayCount: int, completedCount: int, upcoming: Collection<int, Booking>, past: Collection<int, Booking>}
     */
    private function assigned(User $user, bool $demo): array
    {
        $now = CarbonImmutable::now('UTC');
        $today = $this->time->today();
        $bookings = fn (): Builder => Booking::query()->assignedTo($user)->where('is_demo', $demo);
        $rows = fn (Builder $query): Builder => $query->select(['id', 'reference', 'service_id', 'starts_at', 'ends_at', 'status', 'delivery_method', 'is_demo'])->with('service:id,name');
        $current = fn (Builder $query) => $query->where('status', 'confirmed')->where('ends_at', '>', $now);

        return [
            'upcomingCount' => $bookings()->tap($current)->count(),
            'todayCount' => $bookings()->where('status', 'confirmed')
                ->where('starts_at', '>=', $this->time->startOfLocalDay($today))->where('starts_at', '<', $this->time->endOfLocalDay($today))->count(),
            'completedCount' => $bookings()->where('status', 'completed')->count(),
            'upcoming' => $rows($bookings()->tap($current))->orderBy('starts_at')->limit(self::UPCOMING)->get(),
            'past' => $rows($bookings()->where(fn ($q) => $q->where('status', '<>', 'confirmed')->orWhere('ends_at', '<=', $now)))
                ->orderByDesc('starts_at')->limit(self::PAST)->get(),
        ];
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
        $upcoming = $owned->filter(fn (Booking $booking) => $booking->status === 'confirmed' && $booking->ends_at->isFuture())->sortBy('starts_at')->values();

        return ['panel' => 'beneficiary', 'upcoming' => $upcoming, 'ownedCount' => $owned->count()];
    }
}
