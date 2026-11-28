<?php

namespace App\Services\Catalog;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Locks shared by the catalog operations, always taken in the approved order
 * (docs/03-design/ANIS-SERVICES-002.md 4.1): the catalog lock row first, then
 * users, then services. Must run inside the operation's transaction.
 */
class CatalogGuard
{
    /**
     * Serialise creating and reordering services, even on an empty table.
     */
    public function lockCatalog(): void
    {
        $row = DB::table('catalog_locks')->where('name', 'services')->lockForUpdate()->first();

        if ($row === null) {
            throw new CatalogLockUnavailable('The catalog lock row "services" is missing.');
        }
    }

    /**
     * Re-read the acting account under lock and check it may still manage
     * services (REV-TD-02). The instance loaded for the request is not trusted.
     */
    public function lockActor(User $actor): User
    {
        $fresh = User::query()->whereKey($actor->getKey())->lockForUpdate()->first();

        if ($fresh === null || Gate::forUser($fresh)->denies('manage-services')) {
            throw CatalogOperationRefused::notAuthorized();
        }

        return $fresh;
    }
}
