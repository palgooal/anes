<?php

namespace App\Models;

use Database\Factories\ServiceProviderFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Operational profile of a service provider (ANIS-DEV-DEC-003).
 *
 * One profile per account. It has no status of its own: the account status
 * decides whether the provider can work. user_id is not mass assignable.
 */
#[Fillable(['specialization'])]
class ServiceProvider extends Model
{
    /** @use HasFactory<ServiceProviderFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Services this provider is eligible for.
     *
     * @return BelongsToMany<Service, $this>
     */
    public function services(): BelongsToMany
    {
        return $this->belongsToMany(Service::class, 'service_eligibilities')->withPivot('id', 'created_at');
    }

    /**
     * For display only (SVC-BR-36): whether the account could be assigned work
     * now. Assignment itself re-checks every condition (SVC-FUT-05).
     */
    public function isAssignable(): bool
    {
        return $this->user->isActive() && $this->user->role->canProvideServices();
    }
}
