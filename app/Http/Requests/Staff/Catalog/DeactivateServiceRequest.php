<?php

namespace App\Http\Requests\Staff\Catalog;

use App\Services\Catalog\ServiceRules;

/**
 * Deactivating a service needs a reason (SVC-FR-31).
 */
class DeactivateServiceRequest extends CatalogRequest
{
    protected function prepareForValidation(): void
    {
        $this->trimInputs(['reason']);
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return ServiceRules::reasonRules();
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ServiceRules::reasonMessages('اكتب سبب الإيقاف.');
    }
}
