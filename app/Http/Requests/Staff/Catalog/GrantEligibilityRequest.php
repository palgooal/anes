<?php

namespace App\Http\Requests\Staff\Catalog;

/**
 * Making a provider eligible for a service (SVC-FR-60). Eligibility of the
 * account is checked by the business layer under lock.
 */
class GrantEligibilityRequest extends CatalogRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'service_id' => ['required', 'integer', 'exists:services,id'],
            'service_provider_id' => ['required', 'integer', 'exists:service_providers,id'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'service_id.required' => 'اختر الخدمة.',
            'service_id.integer' => 'اختر الخدمة.',
            'service_id.exists' => 'الخدمة غير موجودة.',
            'service_provider_id.required' => 'اختر مقدم الخدمة.',
            'service_provider_id.integer' => 'اختر مقدم الخدمة.',
            'service_provider_id.exists' => 'ملف مقدم الخدمة غير موجود.',
        ];
    }
}
