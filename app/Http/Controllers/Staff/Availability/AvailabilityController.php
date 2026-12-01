<?php

namespace App\Http\Controllers\Staff\Availability;

use App\DeliveryMethod;
use App\Http\Controllers\Controller;
use App\Models\AvailabilityBlock;
use App\Models\AvailabilityRule;
use App\Models\ServiceProvider;
use App\Services\Availability\AvailabilityService;
use App\Services\Availability\BusinessTime;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/**
 * Provider availability, leave and general closures (ANIS-AVAILABILITY-001): everyone's
 * for an administrator, their own for a provider (P2-D01). Writes go through AvailabilityService, which checks
 * every input and the permission again under lock.
 */
class AvailabilityController extends Controller
{
    use HandlesAvailabilityRefusals;

    private const RULE_INPUT = ['weekday', 'start_time', 'end_time', 'delivery_method', 'effective_from', 'effective_to'];

    private const BLOCK_INPUT = ['shape', 'start_date', 'end_date', 'date', 'start_time', 'end_time'];

    public function __construct(private readonly AvailabilityService $availability, private readonly BusinessTime $time) {}

    public function index(Request $request): View|RedirectResponse
    {
        if ($request->user()->cannot('manage-availability')) {
            return redirect()->route('staff.availability.show', $request->user()->serviceProvider);
        }

        $today = $this->time->today();
        $profiles = ServiceProvider::query()->with('user')->orderBy('id')->get();
        $ruleCounts = AvailabilityRule::query()
            ->where(fn ($q) => $q->whereNull('effective_to')->orWhere('effective_to', '>=', $today))
            ->selectRaw('service_provider_id, count(*) as total')->groupBy('service_provider_id')->pluck('total', 'service_provider_id');

        return view('staff.availability.index', ['profiles' => $profiles, 'ruleCounts' => $ruleCounts]);
    }

    public function show(Request $request, ServiceProvider $profile): View
    {
        $this->assertReaches($profile->id);
        $provider = $profile->load('user');
        $today = $this->time->today();
        $showEnded = $request->boolean('ended');

        $rules = AvailabilityRule::query()->where('service_provider_id', $provider->id)->orderBy('weekday')->orderBy('start_time')->get();
        $endedCount = $rules->filter(fn (AvailabilityRule $rule) => $rule->hasEndedBefore($today))->count();

        if (! $showEnded) {
            $rules = $rules->reject(fn (AvailabilityRule $rule) => $rule->hasEndedBefore($today));
        }

        return view('staff.availability.show', [
            'profile' => $provider,
            'rules' => $rules,
            'endedCount' => $endedCount,
            'showEnded' => $showEnded,
            'leave' => $this->currentBlocks($provider->id),
            'today' => $today,
            'methods' => DeliveryMethod::cases(),
        ]);
    }

    public function storeRule(Request $request, ServiceProvider $profile): RedirectResponse
    {
        $this->assertReaches($profile->id);
        $provider = $profile;

        return $this->attempt(function () use ($request, $provider) {
            $this->availability->createRule($request->user(), $provider, $request->only(self::RULE_INPUT));

            return redirect()->route('staff.availability.show', $provider)->with('status', 'أُضيفت فترة التوافر.');
        });
    }

    public function editRule(AvailabilityRule $rule): View
    {
        $this->assertReaches($rule->service_provider_id);

        return view('staff.availability.edit-rule', ['rule' => $rule->load('provider.user'), 'methods' => DeliveryMethod::cases()]);
    }

    public function updateRule(Request $request, AvailabilityRule $rule): RedirectResponse
    {
        $this->assertReaches($rule->service_provider_id);

        return $this->attempt(function () use ($request, $rule) {
            $this->availability->updateRule($request->user(), $rule, $request->only(self::RULE_INPUT));

            return redirect()->route('staff.availability.show', $rule->service_provider_id)->with('status', 'حُفظت فترة التوافر.');
        });
    }

    public function destroyRule(Request $request, AvailabilityRule $rule): RedirectResponse
    {
        $this->assertReaches($rule->service_provider_id);

        return $this->attempt(function () use ($request, $rule) {
            $this->availability->deleteRule($request->user(), $rule);

            return redirect()->route('staff.availability.show', $rule->service_provider_id)->with('status', 'حُذفت فترة التوافر.');
        });
    }

    public function storeLeave(Request $request, ServiceProvider $profile): RedirectResponse
    {
        $this->assertReaches($profile->id);
        $provider = $profile;

        return $this->attempt(function () use ($request, $provider) {
            $this->availability->createBlock($request->user(), $provider, $request->only(self::BLOCK_INPUT));

            return redirect()->route('staff.availability.show', $provider)->with('status', 'أُضيفت الإجازة.');
        });
    }

    public function closures(): View
    {
        return view('staff.availability.closures', ['closures' => $this->currentBlocks(null), 'today' => $this->time->today()]);
    }

    public function storeClosure(Request $request): RedirectResponse
    {
        return $this->attempt(function () use ($request) {
            $this->availability->createBlock($request->user(), null, $request->only([...self::BLOCK_INPUT, 'reason']));

            return redirect()->route('staff.availability.closures')->with('status', 'أُضيف الإغلاق العام.');
        });
    }

    public function editBlock(AvailabilityBlock $block): View
    {
        $this->assertReaches($block->service_provider_id);
        $block->load('provider.user');

        return view('staff.availability.edit-block', ['block' => $block, 'times' => $block->isFullDays() ? null : [
            'date' => $this->time->localDate($block->starts_at),
            'start' => $this->time->localTime($block->starts_at),
            'end' => $this->time->localTime($block->ends_at),
        ]]);
    }

    public function updateBlock(Request $request, AvailabilityBlock $block): RedirectResponse
    {
        $this->assertReaches($block->service_provider_id);

        return $this->attempt(function () use ($request, $block) {
            $this->availability->updateBlock($request->user(), $block, $request->only([...self::BLOCK_INPUT, 'reason']));

            return $this->afterBlock($block, 'حُفظت الفترة.');
        });
    }

    public function destroyBlock(Request $request, AvailabilityBlock $block): RedirectResponse
    {
        $this->assertReaches($block->service_provider_id);

        return $this->attempt(function () use ($request, $block) {
            $this->availability->deleteBlock($request->user(), $block);

            return $this->afterBlock($block, 'حُذفت الفترة.');
        });
    }

    /** Another provider's profile, or a general closure (null), does not exist for a provider (AVL-ERR-01). */
    private function assertReaches(?int $providerId): void
    {
        $user = request()->user();

        abort_unless($user->can('manage-availability') || ($providerId !== null && $user->serviceProvider?->id === $providerId), 404);
    }

    private function afterBlock(AvailabilityBlock $block, string $status): RedirectResponse
    {
        return ($block->isClosure()
            ? redirect()->route('staff.availability.closures')
            : redirect()->route('staff.availability.show', $block->service_provider_id))->with('status', $status);
    }

    /**
     * Leave of one provider, or general closures (null), that have not ended yet, in order.
     *
     * @return Collection<int, AvailabilityBlock>
     */
    private function currentBlocks(?int $providerId)
    {
        $now = CarbonImmutable::now();

        return AvailabilityBlock::query()
            ->when($providerId === null, fn ($q) => $q->whereNull('service_provider_id'), fn ($q) => $q->where('service_provider_id', $providerId))
            ->where(fn ($q) => $q->where('end_date', '>=', $this->time->localDate($now->subDay()))->orWhere('ends_at', '>', $now->format('Y-m-d H:i:s')))
            ->get()
            ->filter(fn (AvailabilityBlock $block) => $block->periodEnd() > $now)
            ->sortBy(fn (AvailabilityBlock $block) => $block->periodStart()->getTimestamp())
            ->values();
    }
}
