<?php

namespace Tests\Support;

use App\Models\AuditLog;
use App\Models\Service;
use App\Models\User;
use App\Services\Catalog\CatalogOperationRefused;
use App\Services\Catalog\ProviderManager;
use App\Services\Catalog\ServiceManager;
use Closure;
use Illuminate\Support\Facades\DB;

/**
 * Helpers for the service catalog business-layer tests.
 */
trait CatalogTesting
{
    protected function manager(): ServiceManager
    {
        return $this->app->make(ServiceManager::class);
    }

    protected function providers(): ProviderManager
    {
        return $this->app->make(ProviderManager::class);
    }

    protected function admin(): User
    {
        return User::factory()->admin()->create();
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    protected function serviceData(array $overrides = []): array
    {
        return array_merge([
            'name' => 'خدمة الدعم الروحي (تجريبي)',
            'description' => 'جلسة فردية عن بعد مع مرشد ديني وروحي.',
            'duration_minutes' => 45,
            'supports_remote' => true,
            'supports_in_person' => false,
        ], $overrides);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    protected function createService(?User $admin = null, array $overrides = []): Service
    {
        return $this->manager()->create($admin ?? $this->admin(), $this->serviceData($overrides));
    }

    /**
     * Run an operation that must be refused; return the refusal.
     */
    protected function assertRefused(Closure $operation, ?string $field = null): CatalogOperationRefused
    {
        try {
            $operation();
        } catch (CatalogOperationRefused $refused) {
            if ($field !== null) {
                $this->assertArrayHasKey($field, $refused->errors, 'Refused on another field: '.json_encode($refused->errors, JSON_UNESCAPED_UNICODE));
            }

            return $refused;
        }

        $this->fail('The operation was not refused.');
    }

    /**
     * A snapshot of every catalog row, to prove a refused or failed operation changed nothing.
     *
     * @return array<string, list<array<string, mixed>>>
     */
    protected function catalogSnapshot(): array
    {
        return [
            'services' => DB::table('services')->orderBy('id')->get()->map(fn ($row) => (array) $row)->all(),
            'audit_logs' => DB::table('audit_logs')->orderBy('id')->get()->map(fn ($row) => (array) $row)->all(),
        ];
    }

    /**
     * The catalog snapshot plus profiles, links and accounts (B3).
     *
     * @return array<string, list<array<string, mixed>>>
     */
    protected function fullSnapshot(): array
    {
        return $this->catalogSnapshot() + [
            'service_providers' => DB::table('service_providers')->orderBy('id')->get()->map(fn ($row) => (array) $row)->all(),
            'service_eligibilities' => DB::table('service_eligibilities')->orderBy('id')->get()->map(fn ($row) => (array) $row)->all(),
            'users' => DB::table('users')->orderBy('id')->get()->map(fn ($row) => (array) $row)->all(),
        ];
    }

    protected function lastAudit(): AuditLog
    {
        return AuditLog::query()->latest('id')->firstOrFail();
    }
}
