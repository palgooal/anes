<?php

namespace App\Http\Requests\Staff\Catalog;

use App\Services\Catalog\ServiceRules;

/**
 * Removing a provider from a service needs a reason (SVC-FR-61).
 */
class RevokeEligibilityRequest extends CatalogRequest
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
        return ServiceRules::reasonMessages('اكتب سبب الإزالة.');
    }
}
