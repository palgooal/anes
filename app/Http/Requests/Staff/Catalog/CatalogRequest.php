<?php

namespace App\Http\Requests\Staff\Catalog;

use App\Services\Catalog\ServiceRules;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Base of the catalog form requests: the manage-services permission is checked
 * before any input is validated. The business layer re-checks it under lock.
 */
abstract class CatalogRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage-services') ?? false;
    }

    /**
     * Trim the given text inputs with the catalog's Unicode whitespace rule.
     *
     * @param  list<string>  $fields
     */
    protected function trimInputs(array $fields): void
    {
        $trimmed = [];

        foreach ($fields as $field) {
            if ($this->has($field)) {
                $trimmed[$field] = ServiceRules::trim($this->input($field));
            }
        }

        $this->merge($trimmed);
    }
}
