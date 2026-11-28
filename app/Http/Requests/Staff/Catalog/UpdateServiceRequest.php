<?php

namespace App\Http\Requests\Staff\Catalog;

use App\Models\Service;

/**
 * Editing a service: the same five fields; its own name does not count as taken.
 */
class UpdateServiceRequest extends StoreServiceRequest
{
    protected function ignoredService(): ?Service
    {
        $service = $this->route('service');

        return $service instanceof Service ? $service : null;
    }
}
