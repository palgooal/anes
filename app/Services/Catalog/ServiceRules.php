<?php

namespace App\Services\Catalog;

use App\Models\Service;
use Illuminate\Support\Facades\Validator;

/**
 * Field rules of a service (SVC-DEC-02, DEC-007), shared by the business layer
 * and, in B4, the form requests. Lengths count characters after trimming.
 */
class ServiceRules
{
    public const NAME_MIN = 3;

    public const NAME_MAX = 150;

    public const DESCRIPTION_MIN = 10;

    public const DESCRIPTION_MAX = 1000;

    public const DURATION_MIN = 15;

    public const DURATION_MAX = 240;

    public const DURATION_STEP = 5;

    public const SPECIALIZATION_MIN = 3;

    public const SPECIALIZATION_MAX = 150;

    public const REASON_MIN = 10;

    public const REASON_MAX = 500;

    private const DURATION_MESSAGE = 'المدة بين 15 و240 دقيقة، بمضاعفات 5.';

    /**
     * Validate and normalise service data. Returns the five fillable fields.
     *
     * @param  array<string, mixed>  $data
     * @return array{name: string, description: string, duration_minutes: int, supports_remote: bool, supports_in_person: bool}
     *
     * @throws CatalogOperationRefused
     */
    public function service(array $data): array
    {
        $input = [
            'name' => self::trimmed($data['name'] ?? null),
            'description' => self::trimmed($data['description'] ?? null),
            'duration_minutes' => $data['duration_minutes'] ?? null,
            'supports_remote' => $data['supports_remote'] ?? null,
            'supports_in_person' => $data['supports_in_person'] ?? null,
        ];

        $validator = Validator::make($input, self::serviceFieldRules(), self::messages());

        if ($validator->fails()) {
            throw new CatalogOperationRefused(array_map(fn (array $messages) => $messages[0], $validator->errors()->toArray()));
        }

        $values = [
            'name' => $input['name'],
            'description' => $input['description'],
            'duration_minutes' => (int) $input['duration_minutes'],
            'supports_remote' => filter_var($input['supports_remote'], FILTER_VALIDATE_BOOLEAN),
            'supports_in_person' => filter_var($input['supports_in_person'], FILTER_VALIDATE_BOOLEAN),
        ];

        $this->deliveryMethods($values['supports_remote'], $values['supports_in_person']);

        return $values;
    }

    /**
     * At least one delivery method, and in-person only once the server allows it
     * (SVC-BR-03, SVC-BR-04).
     *
     * @throws CatalogOperationRefused
     */
    public function deliveryMethods(bool $remote, bool $inPerson): void
    {
        if ($inPerson && ! self::inPersonEnabled()) {
            throw CatalogOperationRefused::because('supports_in_person', 'الجلسات الحضورية غير متاحة حتى اعتماد الجمعية.');
        }

        if (! $remote && ! $inPerson) {
            throw CatalogOperationRefused::because('supports_remote', 'اختر طريقة تقديم واحدة على الأقل.');
        }
    }

    /**
     * A mandatory reason (deactivating a service, removing a provider), trimmed.
     *
     * @throws CatalogOperationRefused
     */
    public function reason(mixed $reason, string $required = 'اكتب السبب.'): string
    {
        $trimmed = self::trimmed($reason);

        $validator = Validator::make(['reason' => $trimmed], self::reasonRules(), self::reasonMessages($required));

        if ($validator->fails()) {
            throw CatalogOperationRefused::because('reason', $validator->errors()->first('reason'));
        }

        return $trimmed;
    }

    /**
     * A provider's specialization (SVC-DEC-02): 3 to 150 characters, trimmed.
     *
     * @throws CatalogOperationRefused
     */
    public function specialization(mixed $specialization): string
    {
        $trimmed = self::trimmed($specialization);

        $validator = Validator::make(['specialization' => $trimmed], self::specializationRules(), self::specializationMessages());

        if ($validator->fails()) {
            throw CatalogOperationRefused::because('specialization', $validator->errors()->first('specialization'));
        }

        return $trimmed;
    }

    public static function inPersonEnabled(): bool
    {
        return (bool) config('services_catalog.in_person_enabled');
    }

    /**
     * Rules of the five service fields, applied to trimmed values.
     *
     * @return array<string, list<string>>
     */
    public static function serviceFieldRules(): array
    {
        return [
            'name' => ['required', 'string', 'min:'.self::NAME_MIN, 'max:'.self::NAME_MAX],
            'description' => ['required', 'string', 'min:'.self::DESCRIPTION_MIN, 'max:'.self::DESCRIPTION_MAX],
            'duration_minutes' => ['required', 'integer', 'between:'.self::DURATION_MIN.','.self::DURATION_MAX, 'multiple_of:'.self::DURATION_STEP],
            'supports_remote' => ['required', 'boolean'],
            'supports_in_person' => ['required', 'boolean'],
        ];
    }

    /**
     * @return array<string, list<string>>
     */
    public static function specializationRules(): array
    {
        return ['specialization' => ['required', 'string', 'min:'.self::SPECIALIZATION_MIN, 'max:'.self::SPECIALIZATION_MAX]];
    }

    /**
     * @return array<string, string>
     */
    public static function specializationMessages(): array
    {
        return [
            'specialization.required' => 'اكتب التخصص.',
            'specialization.string' => 'اكتب التخصص.',
            'specialization.min' => 'التخصص 3 أحرف على الأقل.',
            'specialization.max' => 'التخصص 150 حرفًا على الأكثر.',
        ];
    }

    /**
     * @return array<string, list<string>>
     */
    public static function reasonRules(): array
    {
        return ['reason' => ['required', 'string', 'min:'.self::REASON_MIN, 'max:'.self::REASON_MAX]];
    }

    /**
     * @return array<string, string>
     */
    public static function reasonMessages(string $required = 'اكتب السبب.'): array
    {
        return [
            'reason.required' => $required,
            'reason.string' => $required,
            'reason.min' => 'السبب بين 10 و500 حرف.',
            'reason.max' => 'السبب بين 10 و500 حرف.',
        ];
    }

    /**
     * Trim a string with the same Unicode whitespace rule as service names.
     */
    public static function trim(mixed $value): mixed
    {
        return self::trimmed($value);
    }

    /**
     * @return array<string, string>
     */
    public static function messages(): array
    {
        return [
            'name.required' => 'اكتب اسم الخدمة.',
            'name.string' => 'اكتب اسم الخدمة.',
            'name.min' => 'اسم الخدمة 3 أحرف على الأقل.',
            'name.max' => 'اسم الخدمة 150 حرفًا على الأكثر.',
            'description.required' => 'اكتب وصف الخدمة.',
            'description.string' => 'اكتب وصف الخدمة.',
            'description.min' => 'وصف الخدمة 10 أحرف على الأقل.',
            'description.max' => 'وصف الخدمة 1000 حرف على الأكثر.',
            'duration_minutes.required' => self::DURATION_MESSAGE,
            'duration_minutes.integer' => self::DURATION_MESSAGE,
            'duration_minutes.between' => self::DURATION_MESSAGE,
            'duration_minutes.multiple_of' => self::DURATION_MESSAGE,
            'supports_remote.required' => 'حدد طرق التقديم.',
            'supports_remote.boolean' => 'حدد طرق التقديم.',
            'supports_in_person.required' => 'حدد طرق التقديم.',
            'supports_in_person.boolean' => 'حدد طرق التقديم.',
        ];
    }

    /**
     * Trim a string with the same Unicode whitespace rule as service names.
     */
    private static function trimmed(mixed $value): mixed
    {
        return is_string($value) ? Service::trimName($value) : $value;
    }
}
