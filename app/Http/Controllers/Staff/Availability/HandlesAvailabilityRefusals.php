<?php

namespace App\Http\Controllers\Staff\Availability;

use App\Http\Controllers\Staff\Catalog\CatalogFailureMessages;
use App\Services\Availability\AvailabilityRefused;
use App\Services\Catalog\OperationalFailure;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * How an availability write that did not complete reaches the user, on the same
 * rules as the catalog (HandlesCatalogRefusals): a business refusal goes back to
 * the form with its messages (and, when bookings are affected, their references);
 * an operational database failure with a known outcome goes back with the general
 * "not saved" message (AVL-ERR-12). Everything else stays a server error. Logs
 * carry safe diagnostics only: no SQL text, no bindings, no submitted values.
 */
trait HandlesAvailabilityRefusals
{
    /**
     * @param  Closure(): RedirectResponse  $operation
     */
    protected function attempt(Closure $operation): RedirectResponse
    {
        $connection = DB::connection();
        $level = $connection->transactionLevel();

        try {
            return $operation();
        } catch (AvailabilityRefused $refused) {
            return back()->withErrors($refused->errors)->withInput()->with('affected', $refused->affected);
        } catch (QueryException $failure) {
            $kind = OperationalFailure::kind($failure, $connection->getDriverName());

            if ($kind === null
                || $connection->transactionLevel() !== $level
                || ($level === 0 && OperationalFailure::transactionStillOpen($connection->getRawPdo()))) {
                throw $failure;
            }

            Log::error('Availability operation failed on the database and was rolled back.', OperationalFailure::context($failure) + [
                'failure' => $kind,
                'operation' => request()->route()?->getName(),
                'actor_id' => request()->user()?->getKey(),
            ]);

            return back()->withErrors(['availability' => CatalogFailureMessages::SAVE_FAILED])->withInput();
        }
    }
}
