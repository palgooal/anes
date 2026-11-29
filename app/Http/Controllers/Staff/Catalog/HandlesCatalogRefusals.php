<?php

namespace App\Http\Controllers\Staff\Catalog;

use App\Services\Catalog\CatalogLockUnavailable;
use App\Services\Catalog\CatalogOperationRefused;
use App\Services\Catalog\OperationalFailure;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * How a catalog operation that did not complete reaches the user. Three cases only,
 * each going back to the form with an Arabic message and the submitted input:
 *
 * - CatalogOperationRefused: a business refusal, with its field-keyed messages.
 * - CatalogLockUnavailable: the permanent lock row is missing. The operation still
 *   stops (fail closed, REV-TD-01); the user is told nothing was saved.
 * - SVC-ERR-16: a QueryException that is an operational failure (OperationalFailure:
 *   lock wait timeout, deadlock, lost connection, full or read-only storage), and only
 *   when the outcome is known. A QueryException comes from a statement, never from
 *   COMMIT (Laravel calls PDO::commit() directly, so a failed commit is a
 *   PDOException), so COMMIT was not sent. On top of that the transaction must be
 *   closed on both sides: Laravel's level back to where it was and no transaction
 *   left open on the PDO connection (REV-B6-02).
 *
 * Everything else stays a server error, so mistakes in the data or the code are
 * never hidden: data, integrity, syntax and any other database error, a failure
 * during COMMIT (outcome unknown), a transaction left open, and any other exception.
 * Logs carry safe diagnostics only (OperationalFailure::context): no SQL text, no
 * bindings and no submitted values (SVC-BR-08).
 */
trait HandlesCatalogRefusals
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
        } catch (CatalogOperationRefused $refused) {
            return back()->withErrors($refused->errors)->withInput();
        } catch (CatalogLockUnavailable $missing) {
            Log::critical('Catalog operation refused: the catalog lock row is missing.', $this->failureContext($missing));

            return back()->withErrors(['catalog' => CatalogFailureMessages::CATALOG_NOT_READY])->withInput();
        } catch (QueryException $failure) {
            $kind = OperationalFailure::kind($failure, $connection->getDriverName());

            if ($kind === null
                || $connection->transactionLevel() !== $level
                || ($level === 0 && OperationalFailure::transactionStillOpen($connection->getRawPdo()))) {
                throw $failure;
            }

            Log::error('Catalog operation failed on the database and was rolled back.', $this->failureContext($failure) + ['failure' => $kind]);

            return back()->withErrors(['catalog' => CatalogFailureMessages::SAVE_FAILED])->withInput();
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function failureContext(\Throwable $exception): array
    {
        return OperationalFailure::context($exception) + [
            'operation' => request()->route()?->getName(),
            'actor_id' => request()->user()?->getKey(),
        ];
    }
}
