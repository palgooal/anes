<?php

namespace App\Http\Requests\Staff\Catalog;

use App\Services\Catalog\ServiceRules;

/**
 * Creating a provider profile for an existing account (SVC-FR-50). Whether the
 * account is active, of an allowed role and without a profile is checked by the
 * business layer under lock.
 */
class StoreServiceProviderRequest extends CatalogRequest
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
        return ['user_id' => ['required', 'integer', 'exists:users,id']] + ServiceRules::specializationRules();
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'user_id.required' => 'اختر الحساب.',
            'user_id.integer' => 'اختر الحساب.',
            'user_id.exists' => 'الحساب غير موجود.',
        ] + ServiceRules::specializationMessages();
    }
}
