<?php

namespace App\Http\Requests\Staff\Catalog;

use App\Models\Service;
use App\Services\Catalog\CatalogOperationRefused;
use App\Services\Catalog\ServiceRules;
use Closure;
use Illuminate\Validation\Validator;

/**
 * Creating a service. Only the five service fields are validated and passed on:
 * status, order and name key are never taken from the request.
 */
class StoreServiceRequest extends CatalogRequest
{
    public const FIELDS = ['name', 'description', 'duration_minutes', 'supports_remote', 'supports_in_person'];

    /**
     * An unchecked checkbox sends nothing: it means "not allowed".
     */
    protected function prepareForValidation(): void
    {
        $this->trimInputs(['name', 'description']);
        $this->merge([
            'supports_remote' => $this->input('supports_remote', false),
            'supports_in_person' => $this->input('supports_in_person', false),
        ]);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $rules = ServiceRules::serviceFieldRules();
        $rules['name'][] = $this->uniqueName();

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ServiceRules::messages();
    }

    /**
     * Delivery methods against the server setting (SVC-BR-03, SVC-BR-04).
     *
     * @return list<Closure(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator) {
            $errors = $validator->errors();

            if ($errors->has('supports_remote') || $errors->has('supports_in_person')) {
                return;
            }

            try {
                app(ServiceRules::class)->deliveryMethods(
                    filter_var($this->input('supports_remote'), FILTER_VALIDATE_BOOLEAN),
                    filter_var($this->input('supports_in_person'), FILTER_VALIDATE_BOOLEAN),
                );
            } catch (CatalogOperationRefused $refused) {
                foreach ($refused->errors as $field => $message) {
                    $errors->add($field, $message);
                }
            }
        }];
    }

    /**
     * @return array<string, mixed>
     */
    public function serviceData(): array
    {
        return $this->safe()->only(self::FIELDS);
    }

    /**
     * The service being edited, if any, is excluded from the uniqueness check.
     */
    protected function ignoredService(): ?Service
    {
        return null;
    }

    private function uniqueName(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) {
            if (! is_string($value) || $value === '') {
                return;
            }

            $taken = Service::query()
                ->where('name_key', Service::nameKey($value))
                ->when($this->ignoredService(), fn ($query, Service $service) => $query->whereKeyNot($service->getKey()))
                ->exists();

            if ($taken) {
                $fail('يوجد خدمة بهذا الاسم.');
            }
        };
    }
}
