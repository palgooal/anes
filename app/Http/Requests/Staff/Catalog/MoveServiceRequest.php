<?php

namespace App\Http\Requests\Staff\Catalog;

/**
 * Moving a service one place up or down (SVC-FR-40).
 */
class MoveServiceRequest extends CatalogRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return ['direction' => ['required', 'string', 'in:up,down']];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'direction.required' => 'اتجاه النقل غير صحيح.',
            'direction.string' => 'اتجاه النقل غير صحيح.',
            'direction.in' => 'اتجاه النقل غير صحيح.',
        ];
    }
}
