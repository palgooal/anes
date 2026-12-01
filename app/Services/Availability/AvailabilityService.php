<?php

namespace App\Services\Availability;

use App\AuditAction;
use App\AuditSubject;
use App\DeliveryMethod;
use App\Models\AuditLog;
use App\Models\AvailabilityBlock;
use App\Models\AvailabilityRule;
use App\Models\Service;
use App\Models\ServiceProvider;
use App\Models\User;
use App\Services\Concurrency\LockWait;
use Carbon\CarbonImmutable;
use Closure;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use LogicException;

/**
 * Provider availability (ANIS-AVAILABILITY-001, simplified plan of 2026-11-30):
 * weekly rules, leave and general closures, and the effective availability they
 * produce.
 *
 * Every write runs in one transaction under a short lock wait: the acting
 * account is re-read under lock, then the provider's profile row (or the
 * "closures" lock row for a general closure), then the changed row. The input
 * is checked here for every caller, the change is written, the impact check runs
 * before commit, and the audit entry is recorded. If any step fails, nothing is
 * kept. Lock order: users, service_providers, operation_locks, availability rows
 * (docs/03-design/ANIS-BOOKING-ENGINE-001.md BKE-TD-09 and 15).
 */
class AvailabilityService
{
    private const ATTEMPTS = 3;

    public const MAX_LEAVE_DAYS = 365;

    public const ERR_ORDER = 'يجب أن يكون وقت البداية قبل وقت النهاية في اليوم نفسه.';

    public const ERR_STEP = 'يجب أن تكون الأوقات بمضاعفات 5 دقائق.';

    public const ERR_OVERLAP = 'تتداخل هذه الفترة مع فترة توافر قائمة.';

    public const ERR_IN_PERSON = 'الجلسات الحضورية غير متاحة حاليًا.';

    public const ERR_ENDED = 'لا يمكن تعديل فترة انتهت.';

    public const ERR_STARTED = 'لا يمكن تغيير بداية فترة بدأت بالفعل.';

    public const ERR_REASON = 'يجب أن يكون السبب بين 10 و500 حرف.';

    public const ERR_LEAVE_LENGTH = 'لا يمكن أن تتجاوز الإجازة الواحدة 365 يومًا.';

    public const ERR_SUSPENDED = 'تعديل التوافر موقوف مؤقتًا. تواصل مع مدير النظام.';

    private const RULE_FIELDS = ['service_provider_id', 'weekday', 'start_time', 'end_time', 'delivery_method', 'effective_from', 'effective_to'];

    private const BLOCK_FIELDS = ['service_provider_id', 'start_date', 'end_date', 'starts_at', 'ends_at', 'reason'];

    public function __construct(
        private readonly LockWait $lockWait,
        private readonly AvailabilityImpact $impact,
        private readonly BusinessTime $time,
    ) {}

    // --- Weekly rules ----------------------------------------------------------------------

    /**
     * @param  array<string, mixed>  $data
     */
    public function createRule(User $actor, ServiceProvider $provider, array $data): AvailabilityRule
    {
        $values = $this->ruleValues($data);

        return $this->write(function () use ($actor, $provider, $values) {
            $actor = $this->lockActor($actor);
            $provider = $this->lockProvider($actor, $provider->getKey());
            $already = $this->impact->affectedBookings($provider->id);
            $this->assertRuleIsFree($provider->id, $values);

            $rule = new AvailabilityRule;
            $rule->forceFill(['service_provider_id' => $provider->id] + $this->ruleColumns($values));
            $this->persist($rule);
            $this->checkImpact($provider->id, $already);

            $this->audit($actor, AuditAction::AvailabilityRuleCreated, AuditSubject::AvailabilityRule, $rule->id, [], $this->ruleSnapshot($rule));

            return $rule;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateRule(User $actor, AvailabilityRule $rule, array $data): AvailabilityRule
    {
        $values = $this->ruleValues($data);

        return $this->write(function () use ($actor, $rule, $values) {
            $actor = $this->lockActor($actor);
            $this->lockProvider($actor, $rule->service_provider_id);
            $already = $this->impact->affectedBookings($rule->service_provider_id);
            $locked = $this->lockRow(AvailabilityRule::class, $rule->getKey());
            $before = $this->ruleSnapshot($locked);
            $this->assertRuleIsFree($locked->service_provider_id, $values, $locked->id);

            $locked->forceFill($this->ruleColumns($values));
            $after = $this->ruleSnapshot($locked);

            if ($before === $after) {
                return $locked;
            }

            $this->persist($locked);
            $this->checkImpact($locked->service_provider_id, $already);
            $this->audit($actor, AuditAction::AvailabilityRuleUpdated, AuditSubject::AvailabilityRule, $locked->id, $before, $after);

            return $locked;
        });
    }

    public function deleteRule(User $actor, AvailabilityRule $rule): void
    {
        $this->write(function () use ($actor, $rule) {
            $actor = $this->lockActor($actor);
            $this->lockProvider($actor, $rule->service_provider_id);
            $already = $this->impact->affectedBookings($rule->service_provider_id);
            $locked = $this->lockRow(AvailabilityRule::class, $rule->getKey());
            $before = $this->ruleSnapshot($locked);

            $this->remove($locked);
            $this->checkImpact($locked->service_provider_id, $already);
            $this->audit($actor, AuditAction::AvailabilityRuleDeleted, AuditSubject::AvailabilityRule, $locked->id, $before, []);
        });
    }

    // --- Leave and general closures --------------------------------------------------------

    /**
     * A provider's leave when $provider is given, a general closure otherwise.
     *
     * @param  array<string, mixed>  $data
     */
    public function createBlock(User $actor, ?ServiceProvider $provider, array $data): AvailabilityBlock
    {
        $values = $this->blockValues($data, $provider === null);
        [, $end] = $this->period($values);

        if ($end <= CarbonImmutable::now()) {
            throw AvailabilityRefused::because($values['start_date'] !== null ? 'end_date' : 'date', self::ERR_ENDED);
        }

        return $this->write(function () use ($actor, $provider, $values) {
            $actor = $this->lockActor($actor);
            $providerId = $this->lockBlockOwner($actor, $provider?->getKey());
            $already = $this->impact->affectedBookings($providerId);

            $block = new AvailabilityBlock;
            $block->forceFill(['service_provider_id' => $providerId] + $values);
            $this->persist($block);
            $this->checkImpact($providerId, $already);

            $this->audit($actor, AuditAction::AvailabilityBlockCreated, AuditSubject::AvailabilityBlock, $block->id, [], $this->blockSnapshot($block));

            return $block;
        });
    }

    /**
     * A block that has ended cannot change; one that has started keeps its start
     * and can only change what lies ahead (AVL-BR-18, AVL-BR-24).
     *
     * @param  array<string, mixed>  $data
     */
    public function updateBlock(User $actor, AvailabilityBlock $block, array $data): AvailabilityBlock
    {
        $values = $this->blockValues($data, $block->isClosure());

        return $this->write(function () use ($actor, $block, $values) {
            $actor = $this->lockActor($actor);
            $this->lockBlockOwner($actor, $block->service_provider_id);
            $already = $this->impact->affectedBookings($block->service_provider_id);
            $locked = $this->lockRow(AvailabilityBlock::class, $block->getKey());
            $now = CarbonImmutable::now();

            if ($locked->periodEnd() <= $now) {
                throw AvailabilityRefused::because('availability', self::ERR_ENDED);
            }

            [$start, $end] = $this->period($values);

            if ($locked->periodStart() <= $now && ! $start->equalTo($locked->periodStart())) {
                throw AvailabilityRefused::because($values['start_date'] !== null ? 'start_date' : 'start_time', self::ERR_STARTED);
            }

            if ($end <= $now) {
                throw AvailabilityRefused::because($values['start_date'] !== null ? 'end_date' : 'end_time', self::ERR_ENDED);
            }

            $before = $this->blockSnapshot($locked);
            $locked->forceFill($values);
            $after = $this->blockSnapshot($locked);

            if ($before === $after) {
                return $locked;
            }

            $this->persist($locked);
            $this->checkImpact($locked->service_provider_id, $already);
            $this->audit($actor, AuditAction::AvailabilityBlockUpdated, AuditSubject::AvailabilityBlock, $locked->id, $before, $after);

            return $locked;
        });
    }

    public function deleteBlock(User $actor, AvailabilityBlock $block): void
    {
        $this->write(function () use ($actor, $block) {
            $actor = $this->lockActor($actor);
            $this->lockBlockOwner($actor, $block->service_provider_id);
            $already = $this->impact->affectedBookings($block->service_provider_id);
            $locked = $this->lockRow(AvailabilityBlock::class, $block->getKey());

            if ($locked->periodEnd() <= CarbonImmutable::now()) {
                throw AvailabilityRefused::because('availability', self::ERR_ENDED);
            }

            $before = $this->blockSnapshot($locked);
            $this->remove($locked);
            $this->checkImpact($locked->service_provider_id, $already);
            $this->audit($actor, AuditAction::AvailabilityBlockDeleted, AuditSubject::AvailabilityBlock, $locked->id, $before, []);
        });
    }

    // --- Effective availability (AVL section 8) --------------------------------------------

    /**
     * The provider's effective availability for one delivery method between two local
     * dates (inclusive): the weekly rules in force on each day, joined where they touch
     * or overlap (AVL-BR-29), minus the provider's leave and the general closures
     * (precedence, AVL-BR-27 and 28). Half-open UTC intervals, in order.
     *
     * @return list<array{0: CarbonImmutable, 1: CarbonImmutable}>
     */
    public function effectiveWindows(int $providerId, string $fromDate, string $toDate, DeliveryMethod $method, bool $currentRead = false): array
    {
        $rules = AvailabilityRule::query()
            ->where('service_provider_id', $providerId)
            ->where('delivery_method', $method->value)
            ->where('effective_from', '<=', $toDate)
            ->where(fn ($q) => $q->whereNull('effective_to')->orWhere('effective_to', '>=', $fromDate))
            ->when($currentRead, fn ($q) => $q->sharedLock())
            ->get();

        $windows = [];

        for ($date = $fromDate; $date <= $toDate; $date = $this->nextDate($date)) {
            $weekday = $this->time->weekday($date);

            foreach ($rules as $rule) {
                if ($rule->weekday === $weekday && $rule->effectiveFrom() <= $date && ($rule->effectiveTo() === null || $rule->effectiveTo() >= $date)) {
                    $windows[] = [$this->time->instant($date, $rule->startTime()), $this->time->instant($date, $rule->endTime())];
                }
            }
        }

        $windows = $this->merge($windows);

        if ($windows === []) {
            return [];
        }

        $blocks = AvailabilityBlock::query()
            ->where(fn ($q) => $q->whereNull('service_provider_id')->orWhere('service_provider_id', $providerId))
            ->overlapping($this->time->startOfLocalDay($fromDate), $this->time->endOfLocalDay($toDate))
            ->when($currentRead, fn ($q) => $q->sharedLock())
            ->get()
            ->map(fn (AvailabilityBlock $block) => [$block->periodStart(), $block->periodEnd()])
            ->all();

        return $this->subtract($windows, $blocks);
    }

    // --- Input -------------------------------------------------------------------------------

    /**
     * Internal theoretical slots (AVL-BR-31..43). Provider IDs never leave the
     * application service; BookingService removes occupancy and projects public fields.
     *
     * @param  ?list<int>  $providerIds  Profiles already locked by a booking write.
     * @return list<array{starts_at: CarbonImmutable, ends_at: CarbonImmutable, provider_ids: list<int>, capacity: int, local_start: string}>
     */
    public function candidateSlots(int $serviceId, string $fromDate, string $toDate, DeliveryMethod $method = DeliveryMethod::Remote, bool $currentRead = false, ?array $providerIds = null): array
    {
        $this->validateSlotSettings();
        $fromDate = $this->date($fromDate, 'from', 'تاريخ غير صالح.');
        $toDate = $this->date($toDate, 'to', 'تاريخ غير صالح.');
        if ($fromDate > $toDate) {
            throw AvailabilityRefused::because('range', 'مدى التواريخ معكوس.');
        }

        $service = Service::query()->when($currentRead, fn ($q) => $q->sharedLock())->find($serviceId);
        if (! $service || ! $service->is_active || ! $service->{'supports_'.$method->value}
            || ($method === DeliveryMethod::InPerson && ! config('services_catalog.in_person_enabled'))) {
            return [];
        }

        $now = CarbonImmutable::now('UTC');
        $today = $now->setTimezone($this->time->zone())->format('Y-m-d');
        $horizon = $this->time->startOfLocalDay($today)->setTimezone($this->time->zone())
            ->addDays(config('anis_booking.horizon_days'))->format('Y-m-d');
        $fromDate = max($fromDate, $today);
        $toDate = min($toDate, $horizon);
        if ($fromDate > $toDate) {
            return [];
        }
        $earliest = $now->addMinutes(config('anis_booking.lead_minutes'));
        $interval = config('anis_booking.slot_interval');
        $slots = [];

        foreach ($service->providers()->with(['user' => fn ($q) => $q->when($currentRead, fn ($q) => $q->sharedLock())])
            ->when($providerIds !== null, fn ($q) => $q->whereIn('service_providers.id', $providerIds))
            ->when($currentRead, fn ($q) => $q->sharedLock())->orderBy('service_providers.id')->get() as $provider) {
            if (! $provider->isAssignable()) {
                continue;
            }
            foreach ($this->effectiveWindows($provider->id, $fromDate, $toDate, $method, $currentRead) as [$start, $end]) {
                $local = $start->setTimezone($this->time->zone());
                $remainder = $local->minute % $interval;
                $first = $remainder === 0 ? $start : $start->addMinutes($interval - $remainder);
                for ($at = $first; $at->addMinutes($service->duration_minutes) <= $end; $at = $at->addMinutes($interval)) {
                    if ($at < $earliest) {
                        continue;
                    }
                    $key = $at->toDateTimeString();
                    $slots[$key] ??= ['starts_at' => $at, 'ends_at' => $at->addMinutes($service->duration_minutes), 'provider_ids' => []];
                    $slots[$key]['provider_ids'][] = $provider->id;
                }
            }
        }
        ksort($slots);

        return array_values(array_map(fn ($slot) => $slot + [
            'capacity' => count($slot['provider_ids']),
            'local_start' => $slot['starts_at']->setTimezone($this->time->zone())->format('Y-m-d H:i'),
        ], $slots));
    }

    public function validateSlotSettings(): void
    {
        $interval = config('anis_booking.slot_interval');
        $buffer = config('anis_booking.buffer_minutes');
        $lead = config('anis_booking.lead_minutes');
        $horizon = config('anis_booking.horizon_days');
        if (! in_array($interval, [15, 30, 60], true) || ! is_int($buffer) || $buffer < 0 || $buffer > 60 || $buffer % 5 !== 0
            || ! is_int($lead) || $lead < 0 || $lead > 1435 || ! is_int($horizon) || $horizon < 1 || $horizon > 90) {
            throw AvailabilityRefused::because('settings', 'إعدادات المواعيد غير صالحة.');
        }
        $this->time->zone();
    }

    /**
     * A weekly rule (AVL-FR-05, AVL-BR-08, 09, 12, 13, 15).
     *
     * @param  array<string, mixed>  $data
     * @return array{weekday: int, start_time: string, end_time: string, delivery_method: DeliveryMethod, effective_from: string, effective_to: ?string}
     */
    private function ruleValues(array $data): array
    {
        $weekday = filter_var($data['weekday'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 6]]);

        if ($weekday === false) {
            throw AvailabilityRefused::because('weekday', 'اختر يوم الأسبوع.');
        }

        [$start, $end] = $this->times($data);
        $from = $this->date($data['effective_from'] ?? null, 'effective_from', 'اكتب تاريخ بداية السريان.');
        $to = in_array($data['effective_to'] ?? null, [null, ''], true)
            ? null
            : $this->date($data['effective_to'], 'effective_to', 'تاريخ نهاية السريان غير صالح.');

        if ($to !== null && $to < $from) {
            throw AvailabilityRefused::because('effective_to', 'لا يسبق تاريخ نهاية السريان تاريخ بدايته.');
        }

        return [
            'weekday' => $weekday,
            'start_time' => $start,
            'end_time' => $end,
            'delivery_method' => $this->method($data['delivery_method'] ?? null),
            'effective_from' => $from,
            'effective_to' => $to,
        ];
    }

    /**
     * Leave (no reason, at most 365 days, AVL-BR-17 and 46) or a general closure
     * (reason of 10 to 500 characters, AVL-BR-22). Full days (shape "days") or part
     * of one day (shape "partial"). A reason sent with leave is ignored.
     *
     * @param  array<string, mixed>  $data
     * @return array{start_date: ?string, end_date: ?string, starts_at: ?CarbonImmutable, ends_at: ?CarbonImmutable, reason: ?string}
     */
    private function blockValues(array $data, bool $closure): array
    {
        if (($data['shape'] ?? 'days') === 'partial') {
            $date = $this->date($data['date'] ?? null, 'date', 'اكتب التاريخ.');
            [$start, $end] = $this->times($data);
            $values = ['start_date' => null, 'end_date' => null, 'starts_at' => $this->time->instant($date, $start), 'ends_at' => $this->time->instant($date, $end)];
        } else {
            $from = $this->date($data['start_date'] ?? null, 'start_date', 'اكتب تاريخ البداية.');
            $to = $this->date($data['end_date'] ?? null, 'end_date', 'اكتب تاريخ النهاية.');

            if ($to < $from) {
                throw AvailabilityRefused::because('end_date', 'لا يسبق تاريخ النهاية تاريخ البداية.');
            }

            $days = (new DateTimeImmutable($from))->diff(new DateTimeImmutable($to))->days + 1;

            if (! $closure && $days > self::MAX_LEAVE_DAYS) {
                throw AvailabilityRefused::because('end_date', self::ERR_LEAVE_LENGTH);
            }

            $values = ['start_date' => $from, 'end_date' => $to, 'starts_at' => null, 'ends_at' => null];
        }

        $reason = null;

        if ($closure) {
            $reason = is_string($data['reason'] ?? null) ? Service::trimName($data['reason']) : '';

            if (mb_strlen($reason) < 10 || mb_strlen($reason) > 500) {
                throw AvailabilityRefused::because('reason', self::ERR_REASON);
            }
        }

        return $values + ['reason' => $reason];
    }

    /**
     * @param  array{start_date: ?string, end_date: ?string, starts_at: ?CarbonImmutable, ends_at: ?CarbonImmutable}  $values
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    private function period(array $values): array
    {
        return $values['start_date'] !== null
            ? [$this->time->startOfLocalDay($values['start_date']), $this->time->endOfLocalDay($values['end_date'])]
            : [$values['starts_at'], $values['ends_at']];
    }

    /**
     * Start and end "HH:MM" of one local day: start before end, so no window crosses
     * midnight (AVL-BR-08), and multiples of 5 minutes (AVL-BR-09).
     *
     * @param  array<string, mixed>  $data
     * @return array{0: string, 1: string}
     */
    private function times(array $data): array
    {
        $start = $this->clock($data['start_time'] ?? null, 'start_time');
        $end = $this->clock($data['end_time'] ?? null, 'end_time');

        if ($start >= $end) {
            throw AvailabilityRefused::because('end_time', self::ERR_ORDER);
        }

        return [$start, $end];
    }

    private function clock(mixed $value, string $field): string
    {
        if (! is_string($value) || ! preg_match('/^([01]\d|2[0-3]):([0-5]\d)$/', $value, $parts)) {
            throw AvailabilityRefused::because($field, 'اكتب الوقت بالصيغة ساعة:دقيقة.');
        }

        if ((int) $parts[2] % 5 !== 0) {
            throw AvailabilityRefused::because($field, self::ERR_STEP);
        }

        return $value;
    }

    private function date(mixed $value, string $field, string $message): string
    {
        $parsed = is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)
            ? DateTimeImmutable::createFromFormat('!Y-m-d', $value)
            : false;

        if ($parsed === false || $parsed->format('Y-m-d') !== $value) {
            throw AvailabilityRefused::because($field, $message);
        }

        return $value;
    }

    private function method(mixed $value): DeliveryMethod
    {
        $method = is_string($value) ? DeliveryMethod::tryFrom($value) : null;

        if ($method === null) {
            throw AvailabilityRefused::because('delivery_method', 'اختر طريقة التقديم.');
        }

        if (! $method->isEnabled()) {
            throw AvailabilityRefused::because('delivery_method', self::ERR_IN_PERSON);
        }

        return $method;
    }

    // --- Checks under lock ---------------------------------------------------------------------

    /**
     * No two rules of a provider on the same weekday overlap in time while their
     * effective ranges overlap, whatever their methods (AVL-BR-14). Touching is allowed.
     *
     * @param  array{weekday: int, start_time: string, end_time: string, effective_from: string, effective_to: ?string}  $values
     */
    private function assertRuleIsFree(int $providerId, array $values, ?int $except = null): void
    {
        $others = AvailabilityRule::query()
            ->where('service_provider_id', $providerId)
            ->where('weekday', $values['weekday'])
            ->when($except, fn ($q) => $q->whereKeyNot($except))
            ->get();

        foreach ($others as $other) {
            $timesOverlap = $other->startTime() < $values['end_time'] && $values['start_time'] < $other->endTime();
            $rangesOverlap = ($values['effective_to'] === null || $other->effectiveFrom() <= $values['effective_to'])
                && ($other->effectiveTo() === null || $values['effective_from'] <= $other->effectiveTo());

            if ($timesOverlap && $rangesOverlap) {
                throw AvailabilityRefused::because('start_time', self::ERR_OVERLAP);
            }
        }
    }

    /**
     * The impact check (AVL-FR-16), after the write and before commit: only bookings this
     * change takes out of availability refuse it, not those that were already outside.
     *
     * @param  array<int, string>  $already  the answer before the write
     */
    private function checkImpact(?int $providerId, array $already): void
    {
        $affected = array_diff_key($this->impact->affectedBookings($providerId), $already);

        if ($affected !== []) {
            throw AvailabilityRefused::affectsBookings(array_values($affected));
        }
    }

    /**
     * Re-read the acting account under lock and check it may still manage availability,
     * its own (P2-D01) or everyone's. The instance loaded for the request is not trusted.
     */
    private function lockActor(User $actor): User
    {
        $fresh = User::query()->whereKey($actor->getKey())->lockForUpdate()->first();

        // No profile is read before its lock: that would start an InnoDB snapshot too early.
        if ($fresh === null || (Gate::forUser($fresh)->denies('manage-availability')
            && ! ($fresh->isActive() && $fresh->role->canProvideServices()))) {
            throw AvailabilityRefused::notAuthorized();
        }

        return $fresh;
    }

    private function assertManages(User $actor): void
    {
        if (Gate::forUser($actor)->denies('manage-availability')) {
            throw AvailabilityRefused::notAuthorized();
        }
    }

    private function lockProvider(User $actor, int $providerId): ServiceProvider
    {
        $provider = ServiceProvider::query()->whereKey($providerId)->lockForUpdate()->first();

        if ($provider === null) {
            throw AvailabilityRefused::because('availability', 'ملف مقدم الخدمة غير موجود.');
        }

        // AVL-FR-02: a provider reaches only their own profile.
        if ($provider->user_id !== $actor->id) {
            $this->assertManages($actor);
        }

        // The impact check reads closures, and a closure's check reads rules: without this
        // the two writes could deadlock. Providers do not wait for each other.
        if (DB::table('operation_locks')->where('name', 'closures')->sharedLock()->first() === null) {
            throw new LogicException('The lock row "closures" is missing.');
        }

        return $provider;
    }

    /**
     * Leave is serialised on the provider's profile row; general closures on the
     * permanent "closures" lock row. Returns the provider id (null for a closure).
     */
    private function lockBlockOwner(User $actor, ?int $providerId): ?int
    {
        if ($providerId !== null) {
            return $this->lockProvider($actor, $providerId)->id;
        }

        $this->assertManages($actor);

        if (DB::table('operation_locks')->where('name', 'closures')->lockForUpdate()->first() === null) {
            throw new LogicException('The lock row "closures" is missing.');
        }

        return null;
    }

    /**
     * @template T of AvailabilityRule|AvailabilityBlock
     *
     * @param  class-string<T>  $model
     * @return T
     */
    private function lockRow(string $model, int $id): AvailabilityRule|AvailabilityBlock
    {
        $row = $model::query()->whereKey($id)->lockForUpdate()->first();

        if ($row === null) {
            throw AvailabilityRefused::because('availability', 'الفترة غير موجودة. ربما حُذفت.');
        }

        return $row;
    }

    // --- Writing -------------------------------------------------------------------------------

    /**
     * The operation's transaction, retried on deadlock or lock wait timeout, under the
     * short lock wait. Refused outright while bookings are switched on but the impact
     * check is still the provisional one (AVL-FR-23).
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    private function write(Closure $callback): mixed
    {
        if (config('anis_booking.mode', 'off') !== 'off' && $this->impact->isProvisional()) {
            Log::warning('Availability write refused: bookings are switched on while the impact check is provisional.');

            throw AvailabilityRefused::because('availability', self::ERR_SUSPENDED);
        }

        return $this->lockWait->run(
            fn () => DB::transaction($callback, self::ATTEMPTS),
            (int) config('anis_booking.lock_wait_seconds', 5),
            'Availability',
        );
    }

    private function persist(AvailabilityRule|AvailabilityBlock $row): void
    {
        if (! $row->save() || ! $row->exists) {
            throw new LogicException('The availability row was not saved.');
        }
    }

    private function remove(AvailabilityRule|AvailabilityBlock $row): void
    {
        if ($row::query()->whereKey($row->getKey())->delete() !== 1) {
            throw new LogicException('The availability row was not deleted.');
        }
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private function ruleColumns(array $values): array
    {
        return [
            'weekday' => $values['weekday'],
            'start_time' => $values['start_time'].':00',
            'end_time' => $values['end_time'].':00',
            'delivery_method' => $values['delivery_method'],
            'effective_from' => $values['effective_from'],
            'effective_to' => $values['effective_to'],
        ];
    }

    /**
     * @return array<string, int|string|null>
     */
    private function ruleSnapshot(AvailabilityRule $rule): array
    {
        return [
            'service_provider_id' => $rule->service_provider_id,
            'weekday' => $rule->weekday,
            'start_time' => $rule->startTime(),
            'end_time' => $rule->endTime(),
            'delivery_method' => $rule->delivery_method->value,
            'effective_from' => $rule->effectiveFrom(),
            'effective_to' => $rule->effectiveTo(),
        ];
    }

    /**
     * @return array<string, int|string|null>
     */
    private function blockSnapshot(AvailabilityBlock $block): array
    {
        return [
            'service_provider_id' => $block->service_provider_id,
            'start_date' => $block->start_date?->format('Y-m-d'),
            'end_date' => $block->end_date?->format('Y-m-d'),
            'starts_at' => $block->starts_at?->utc()->format('Y-m-d H:i:s'),
            'ends_at' => $block->ends_at?->utc()->format('Y-m-d H:i:s'),
            'reason' => $block->reason,
        ];
    }

    /**
     * Old and new values of the fields that differ. The provider is always named
     * when there is one, so the entry shows whose availability changed (AVL-FR-34).
     *
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     */
    private function audit(User $actor, AuditAction $action, AuditSubject $subject, int $id, array $before, array $after): void
    {
        $changes = [];

        foreach (array_unique([...array_keys($before), ...array_keys($after)]) as $field) {
            $old = $before[$field] ?? null;
            $new = $after[$field] ?? null;

            if ($old !== $new || ($field === 'service_provider_id' && $new !== null)) {
                $changes[$field] = ['old' => $old, 'new' => $new];
            }
        }

        AuditLog::record($actor, $action, $subject, $id, $changes);
    }

    // --- Intervals -----------------------------------------------------------------------------

    private function nextDate(string $date): string
    {
        return (new DateTimeImmutable($date))->modify('+1 day')->format('Y-m-d');
    }

    /**
     * Join intervals that overlap or touch.
     *
     * @param  list<array{0: CarbonImmutable, 1: CarbonImmutable}>  $intervals
     * @return list<array{0: CarbonImmutable, 1: CarbonImmutable}>
     */
    private function merge(array $intervals): array
    {
        usort($intervals, fn ($a, $b) => $a[0] <=> $b[0]);
        $merged = [];

        foreach ($intervals as [$start, $end]) {
            $last = array_key_last($merged);

            if ($last !== null && $start <= $merged[$last][1]) {
                $merged[$last][1] = max($merged[$last][1], $end);
            } else {
                $merged[] = [$start, $end];
            }
        }

        return $merged;
    }

    /**
     * @param  list<array{0: CarbonImmutable, 1: CarbonImmutable}>  $windows  merged, in order
     * @param  list<array{0: CarbonImmutable, 1: CarbonImmutable}>  $holes
     * @return list<array{0: CarbonImmutable, 1: CarbonImmutable}>
     */
    private function subtract(array $windows, array $holes): array
    {
        foreach ($this->merge($holes) as [$holeStart, $holeEnd]) {
            $next = [];

            foreach ($windows as [$start, $end]) {
                if ($holeEnd <= $start || $holeStart >= $end) {
                    $next[] = [$start, $end];

                    continue;
                }

                if ($holeStart > $start) {
                    $next[] = [$start, $holeStart];
                }

                if ($holeEnd < $end) {
                    $next[] = [$holeEnd, $end];
                }
            }

            $windows = $next;
        }

        return $windows;
    }
}
