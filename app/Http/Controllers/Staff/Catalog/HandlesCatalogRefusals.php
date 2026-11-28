<?php

namespace App\Http\Controllers\Staff\Catalog;

use App\Services\Catalog\CatalogOperationRefused;
use Closure;
use Illuminate\Http\RedirectResponse;

/**
 * A business refusal goes back to the form with its Arabic messages, keyed by
 * field, and the submitted input. Only CatalogOperationRefused is caught: any
 * other exception (including a missing lock row or a failed write) is a server
 * error and is never shown to the user in detail.
 */
trait HandlesCatalogRefusals
{
    /**
     * @param  Closure(): RedirectResponse  $operation
     */
    protected function attempt(Closure $operation): RedirectResponse
    {
        try {
            return $operation();
        } catch (CatalogOperationRefused $refused) {
            return back()->withErrors($refused->errors)->withInput();
        }
    }
}
