<?php

namespace App\Services\Catalog;

use App\Models\Service;

/**
 * The single source of active services, independent of any channel
 * (SVC-DEC-01, SVC-BR-00, SVC-FR-90 and 91).
 *
 * Returns only id, name and description, in display order. No provider,
 * availability or booking data, and no display text: each channel formats the
 * list and its own empty state. Not wired to the website or WhatsApp yet.
 */
class ActiveServices
{
    /**
     * @return list<array{id: int, name: string, description: string}>
     */
    public function all(): array
    {
        return Service::query()
            ->active()
            ->get(['id', 'name', 'description'])
            ->map(fn (Service $service): array => [
                'id' => $service->id,
                'name' => $service->name,
                'description' => $service->description,
            ])
            ->values()
            ->all();
    }
}
