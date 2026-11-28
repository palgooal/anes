<?php

namespace App\Http\Requests\Staff\Catalog;

use App\Services\Catalog\ServiceRules;

/**
 * Editing a provider profile: the specialization only (SVC-FR-52).
 */
class UpdateServiceProviderRequest extends CatalogRequest
{
    protected function prepareForValidation(): void
    {
        $this->trimInputs(['specialization']);
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return ServiceRules::specializationRules();
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ServiceRules::specializationMessages();
    }
}
