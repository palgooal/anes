<?php

namespace App\Services\Catalog;

use App\AuditAction;
use App\AuditSubject;
use App\Models\AuditLog;
use App\Models\Service;
use App\Models\ServiceEligibility;
use App\Models\ServiceProvider;
use App\Models\User;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Service provider profiles and eligibility links (ANIS-SERVICES-001 9 and 10,
 * ANIS-DEV-DEC-003 and 004, docs/03-design/ANIS-SERVICES-002.md 3 and 4).
 *
 * Lock order, shared with ServiceManager: users (ascending id), then services,
 * then service_providers, then service_eligibilities. Every write re-reads what
 * it depends on under lock, verifies the write and records the audit entry in
 * the same transaction. Profiles are never deleted, and no account is created.
 * A link only records eligibility: it does not make a service bookable or
 * assign anyone (SVC-BR-42, SVC-FUT-05).
 */
class ProviderManager
{
    private const ATTEMPTS = 3;

    private const DUPLICATE_PROFILE = 'لهذا الحساب ملف مقدم خدمة.';

    private const DUPLICATE_LINK = 'مقدم الخدمة مرتبط بهذه الخدمة.';

    public function __construct(
        private readonly CatalogGuard $guard,
        private readonly ServiceRules $rules,
    ) {}

    /**
     * Create the profile of an existing active Guide or Fiqh account (SVC-FR-50,
     * SVC-BR-30 to 33). Grants no eligibility.
     */
    public function createProfile(User $actor, User $account, mixed $specialization): ServiceProvider
    {
        $specialization = $this->rules->specialization($specialization);

        return $this->guardingUnique('service_providers', 'user_id', 'user_id', self::DUPLICATE_PROFILE, fn () => $this->transaction(function () use ($actor, $account, $specialization) {
            [$actor, $account] = $this->guard->lockActorAndAccount($actor, $account->getKey());
            $this->assertCanProvide($account, 'user_id', 'لا يمكن إنشاء ملف لحساب غير نشط.');

            if (ServiceProvider::query()->where('user_id', $account->id)->lockForUpdate()->exists()) {
                throw CatalogOperationRefused::because('user_id', self::DUPLICATE_PROFILE);
            }

            $profile = new ServiceProvider(['specialization' => $specialization]);
            $profile->forceFill(['user_id' => $account->id]);
            $this->persist($profile);

            AuditLog::record($actor, AuditAction::ProviderCreated, AuditSubject::ServiceProvider, $profile->id, [
                'user_id' => ['old' => null, 'new' => $account->id],
                'specialization' => ['old' => null, 'new' => $specialization],
            ]);

            return $profile;
        }));
    }

    /**
     * Change the specialization only (SVC-FR-52). The account never changes. A
     * suspended account's profile can still be edited: editing grants nothing.
     */
    public function updateSpecialization(User $actor, ServiceProvider $profile, mixed $specialization): ServiceProvider
    {
        $specialization = $this->rules->specialization($specialization);

        return $this->transaction(function () use ($actor, $profile, $specialization) {
            $actor = $this->guard->lockActor($actor);
            $locked = $this->lockProfile($profile);
            $before = $locked->specialization;

            if ($before === $specialization) {
                return $locked;
            }

            $locked->specialization = $specialization;
            $this->persist($locked);

            AuditLog::record($actor, AuditAction::ProviderUpdated, AuditSubject::ServiceProvider, $locked->id, [
                'specialization' => ['old' => $before, 'new' => $specialization],
            ]);

            return $locked;
        });
    }

    /**
     * Make a provider eligible for a service (SVC-FR-60, SVC-BR-40 and 41). The
     * service may be inactive. The account must be active with an allowed role.
     */
    public function grant(User $actor, Service $service, ServiceProvider $profile): ServiceEligibility
    {
        return $this->guardingUnique('service_eligibilities', 'service_provider_id', 'service_provider_id', self::DUPLICATE_LINK, fn () => $this->transaction(function () use ($actor, $service, $profile) {
            // user_id never changes after creation, so it can locate the account to lock.
            $accountId = (int) ServiceProvider::query()->whereKey($profile->getKey())->value('user_id');
            [$actor, $account] = $this->guard->lockActorAndAccount($actor, $accountId);
            $lockedService = $this->lockService($service);
            $locked = $this->lockProfile($profile);

            if ($account === null || (int) $locked->user_id !== (int) $account->id) {
                throw CatalogOperationRefused::because('service_provider_id', 'ملف مقدم الخدمة غير موجود.');
            }

            $this->assertCanProvide($account, 'service_provider_id', 'حساب مقدم الخدمة غير نشط.');

            if ($this->link($lockedService, $locked) !== null) {
                throw CatalogOperationRefused::because('service_provider_id', self::DUPLICATE_LINK);
            }

            $link = new ServiceEligibility;
            $link->forceFill(['service_id' => $lockedService->id, 'service_provider_id' => $locked->id]);
            $this->persist($link);

            AuditLog::record($actor, AuditAction::EligibilityGranted, AuditSubject::ServiceEligibility, $link->id, [
                'service_id' => ['old' => null, 'new' => $lockedService->id],
                'service_provider_id' => ['old' => null, 'new' => $locked->id],
            ]);

            return $link;
        }));
    }

    /**
     * Remove an eligibility link with a mandatory reason (SVC-FR-61, TD-02). Works
     * even if the provider is no longer eligible. The service, the profile, the
     * account and any other link stay as they are (SVC-BR-43).
     */
    public function revoke(User $actor, Service $service, ServiceProvider $profile, mixed $reason): void
    {
        $reason = $this->rules->reason($reason, 'اكتب سبب الإزالة.');

        $this->transaction(function () use ($actor, $service, $profile, $reason) {
            $actor = $this->guard->lockActor($actor);
            $lockedService = $this->lockService($service);
            $locked = $this->lockProfile($profile);
            $link = $this->link($lockedService, $locked);

            if ($link === null) {
                throw CatalogOperationRefused::because('service_provider_id', 'مقدم الخدمة غير مرتبط بهذه الخدمة.');
            }

            if ($link->delete() !== true || ServiceEligibility::query()->whereKey($link->id)->exists()) {
                throw new LogicException('The eligibility link was not deleted.');
            }

            AuditLog::record($actor, AuditAction::EligibilityRevoked, AuditSubject::ServiceEligibility, $link->id, [
                'service_id' => ['old' => $lockedService->id, 'new' => null],
                'service_provider_id' => ['old' => $locked->id, 'new' => null],
            ], $reason);
        });
    }

    /**
     * Active account with a role allowed to provide services (SVC-DEC-03),
     * checked on the row read under lock.
     */
    private function assertCanProvide(?User $account, string $field, string $inactive): void
    {
        if ($account === null) {
            throw CatalogOperationRefused::because($field, 'الحساب غير موجود.');
        }

        if (! $account->isActive()) {
            throw CatalogOperationRefused::because($field, $inactive);
        }

        if (! $account->role->canProvideServices()) {
            throw CatalogOperationRefused::because($field, 'هذا الدور غير مؤهل لتقديم الخدمات حاليًا.');
        }
    }

    private function lockService(Service $service): Service
    {
        return Service::query()->whereKey($service->getKey())->lockForUpdate()->first()
            ?? throw CatalogOperationRefused::because('catalog', 'الخدمة غير موجودة.');
    }

    private function lockProfile(ServiceProvider $profile): ServiceProvider
    {
        return ServiceProvider::query()->whereKey($profile->getKey())->lockForUpdate()->first()
            ?? throw CatalogOperationRefused::because('service_provider_id', 'ملف مقدم الخدمة غير موجود.');
    }

    private function link(Service $service, ServiceProvider $profile): ?ServiceEligibility
    {
        return ServiceEligibility::query()
            ->where('service_id', $service->id)
            ->where('service_provider_id', $profile->id)
            ->lockForUpdate()
            ->first();
    }

    /**
     * Save and confirm the write: a save cancelled by a listener returns false.
     */
    private function persist(ServiceProvider|ServiceEligibility $model): void
    {
        if (! $model->save() || ! $model->exists) {
            throw new LogicException('The '.class_basename($model).' was not saved.');
        }
    }

    /**
     * A request racing another for the same profile or link: the unique index
     * decides and the loser gets the duplicate message. Other database errors,
     * including other unique violations, are rethrown.
     *
     * @template T
     *
     * @param  callable(): T  $operation
     * @return T
     */
    private function guardingUnique(string $table, string $column, string $field, string $message, callable $operation): mixed
    {
        try {
            return $operation();
        } catch (UniqueConstraintViolationException $exception) {
            $text = $exception->getMessage();

            if (str_contains($text, $table) && str_contains($text, $column)) {
                throw CatalogOperationRefused::because($field, $message);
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
