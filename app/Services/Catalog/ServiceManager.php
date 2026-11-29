<?php

namespace App\Services\Catalog;

use App\AuditAction;
use App\AuditSubject;
use App\Models\AuditLog;
use App\Models\Service;
use App\Models\User;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Creating, editing, activating, deactivating and ordering services
 * (ANIS-SERVICES-001 3 to 8, docs/03-design/ANIS-SERVICES-002.md 3 and 4).
 *
 * Every write runs in one transaction that re-reads the acting account and the
 * service under lock, re-checks every condition, writes, verifies the write and
 * records the audit entry. If any step fails, nothing is kept. There is no delete.
 */
class ServiceManager
{
    private const ATTEMPTS = 3;

    private const DUPLICATE_NAME = 'يوجد خدمة بهذا الاسم.';

    private const FIELDS = ['name', 'description', 'duration_minutes', 'supports_remote', 'supports_in_person'];

    public function __construct(
        private readonly CatalogGuard $guard,
        private readonly ServiceRules $rules,
    ) {}

    /**
     * Create an inactive service, placed after the existing ones (SVC-FR-10 to 12).
     *
     * @param  array<string, mixed>  $data
     */
    public function create(User $actor, array $data): Service
    {
        $values = $this->rules->service($data);

        return $this->guardingNames(fn () => $this->transaction(function () use ($actor, $values) {
            $this->guard->lockCatalog();
            $actor = $this->guard->lockActor($actor);
            $this->assertNameIsFree($values['name']);

            $service = new Service($values);
            $service->forceFill(['is_active' => false, 'sort_order' => $this->nextPosition()]);
            $this->persist($service);

            AuditLog::record($actor, AuditAction::ServiceCreated, AuditSubject::Service, $service->id, $this->changes(
                [],
                $service->only([...self::FIELDS, 'is_active', 'sort_order']),
            ));

            return $service;
        }));
    }

    /**
     * Edit the five fields. The activation status is never touched (SVC-FR-14).
     * An edit that changes nothing writes nothing and records nothing.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(User $actor, Service $service, array $data): Service
    {
        $values = $this->rules->service($data);

        return $this->guardingNames(fn () => $this->transaction(function () use ($actor, $service, $values) {
            $actor = $this->guard->lockActor($actor);
            $locked = $this->lockService($service);

            $before = $locked->only(self::FIELDS);
            $locked->fill($values);

            if (! $locked->isDirty()) {
                return $locked;
            }

            if ($locked->isDirty('name_key')) {
                $this->assertNameIsFree($values['name'], $locked);
            }

            $this->persist($locked);

            AuditLog::record($actor, AuditAction::ServiceUpdated, AuditSubject::Service, $locked->id, $this->changes(
                $before,
                $locked->only(self::FIELDS),
            ));

            return $locked;
        }));
    }

    /**
     * Activate an inactive service (SVC-FR-30). No eligible provider is required,
     * and an active service is not thereby bookable (SVC-ASM-02).
     */
    public function activate(User $actor, Service $service): Service
    {
        return $this->transaction(function () use ($actor, $service) {
            $actor = $this->guard->lockActor($actor);
            $locked = $this->lockService($service);

            if ($locked->is_active) {
                throw CatalogOperationRefused::because('catalog', 'الخدمة مفعّلة مسبقًا.');
            }

            $this->rules->deliveryMethods($locked->supports_remote, $locked->supports_in_person);

            $this->switchStatus($actor, $locked, true, AuditAction::ServiceActivated);

            return $locked;
        });
    }

    /**
     * Stop new bookings on an active service, with a mandatory reason (SVC-FR-31).
     * Eligibility links and service data are kept (SVC-BR-13).
     */
    public function deactivate(User $actor, Service $service, mixed $reason): Service
    {
        $reason = $this->rules->reason($reason, 'اكتب سبب الإيقاف.');

        return $this->transaction(function () use ($actor, $service, $reason) {
            $actor = $this->guard->lockActor($actor);
            $locked = $this->lockService($service);

            if (! $locked->is_active) {
                throw CatalogOperationRefused::because('catalog', 'الخدمة موقوفة مسبقًا.');
            }

            $this->switchStatus($actor, $locked, false, AuditAction::ServiceDeactivated, $reason);

            return $locked;
        });
    }

    /**
     * Move a service one place up or down. The whole order is renumbered 1..n
     * under the catalog lock and recorded as one entry (SVC-BR-22, SVC-BR-57).
     */
    public function move(User $actor, Service $service, string $direction): Service
    {
        if (! in_array($direction, ['up', 'down'], true)) {
            throw CatalogOperationRefused::because('direction', 'اتجاه النقل غير صحيح.');
        }

        return $this->transaction(function () use ($actor, $service, $direction) {
            $this->guard->lockCatalog();
            $actor = $this->guard->lockActor($actor);

            // Lock in ascending id (the approved lock order), then sort for display.
            $services = Service::query()->orderBy('id')->lockForUpdate()->get()
                ->sortBy([['sort_order', 'asc'], ['created_at', 'asc'], ['id', 'asc']])
                ->values()
                ->all();
            $before = array_map(fn (Service $item) => $item->id, $services);
            $index = array_search($service->getKey(), $before, true);

            if ($index === false) {
                throw CatalogOperationRefused::because('catalog', 'الخدمة غير موجودة.');
            }

            $target = $direction === 'up' ? $index - 1 : $index + 1;

            if (! isset($services[$target])) {
                throw CatalogOperationRefused::because('direction', $direction === 'up' ? 'الخدمة في أعلى القائمة.' : 'الخدمة في آخر القائمة.');
            }

            $moved = $services[$index];
            $oldPosition = $moved->sort_order;
            [$services[$index], $services[$target]] = [$services[$target], $services[$index]];

            $this->renumber($services);
            $after = array_map(fn (Service $item) => $item->id, $services);

            AuditLog::record($actor, AuditAction::ServiceReordered, AuditSubject::Service, $moved->id, [
                'sort_order' => ['old' => $oldPosition, 'new' => $target + 1],
                'order' => ['old' => $before, 'new' => $after],
            ]);

            return $moved->refresh();
        });
    }

    private function switchStatus(User $actor, Service $service, bool $active, AuditAction $action, ?string $reason = null): void
    {
        $service->forceFill(['is_active' => $active]);
        $this->persist($service);

        AuditLog::record($actor, $action, AuditSubject::Service, $service->id, [
            'is_active' => ['old' => ! $active, 'new' => $active],
        ], $reason);
    }

    /**
     * Re-read the service under lock; the instance passed in is not trusted.
     */
    private function lockService(Service $service): Service
    {
        $locked = Service::query()->whereKey($service->getKey())->lockForUpdate()->first();

        if ($locked === null) {
            throw CatalogOperationRefused::because('catalog', 'الخدمة غير موجودة.');
        }

        return $locked;
    }

    private function assertNameIsFree(string $name, ?Service $except = null): void
    {
        $taken = Service::query()
            ->where('name_key', Service::nameKey($name))
            ->when($except, fn ($query) => $query->whereKeyNot($except->getKey()))
            ->exists();

        if ($taken) {
            throw CatalogOperationRefused::because('name', self::DUPLICATE_NAME);
        }
    }

    /**
     * The next position, read under the catalog lock (contiguous order).
     */
    private function nextPosition(): int
    {
        return (int) Service::query()->max('sort_order') + 1;
    }

    /**
     * Give each service its position 1..n, writing only rows that change and
     * checking that each of those writes hit exactly one row.
     *
     * @param  list<Service>  $services
     */
    private function renumber(array $services): void
    {
        foreach ($services as $position => $service) {
            if ($service->sort_order === $position + 1) {
                continue;
            }

            $updated = Service::query()->whereKey($service->id)->update(['sort_order' => $position + 1, 'updated_at' => now()]);

            if ($updated !== 1) {
                throw new LogicException("Reordering did not update service {$service->id}.");
            }
        }
    }

    /**
     * Save and confirm the write: a save cancelled by a listener returns false
     * without an exception.
     */
    private function persist(Service $service): void
    {
        if (! $service->save() || ! $service->exists) {
            throw new LogicException('The service was not saved.');
        }
    }

    /**
     * Old and new values of the fields that differ.
     *
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     * @return array<string, array{old: mixed, new: mixed}>
     */
    private function changes(array $before, array $after): array
    {
        $changes = [];

        foreach ($after as $field => $value) {
            $old = $before[$field] ?? null;

            if ($old !== $value) {
                $changes[$field] = ['old' => $old, 'new' => $value];
            }
        }

        return $changes;
    }

    /**
     * Two requests racing for the same name: the unique index decides, and the
     * loser gets the duplicate-name message. Any other database error is rethrown.
     *
     * @template T
     *
     * @param  callable(): T  $operation
     * @return T
     */
    private function guardingNames(callable $operation): mixed
    {
        try {
            return $operation();
        } catch (UniqueConstraintViolationException $exception) {
            if (str_contains($exception->getMessage(), 'name_key')) {
                throw CatalogOperationRefused::because('name', self::DUPLICATE_NAME);
            }

            throw $exception;
        }
    }

    /**
     * The operation's transaction, retried on deadlock or lock wait timeout, under the
     * catalog's short lock wait (T02-01a, CatalogGuard::withLockWait).
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    private function transaction(Closure $callback): mixed
    {
        return $this->guard->withLockWait(fn () => DB::transaction($callback, self::ATTEMPTS));
    }
}
