<?php

namespace App\Http\Requests\Staff;

use App\PhoneNumber;
use App\Services\Booking\BookingService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Messages per field for a booking the administrator enters (MB-D1 to D5). The rules are
 * BookingService's own, with an optional email; BookingAdmin checks them again, and the
 * permission, under lock.
 */
class StoreStaffBookingRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $phone = $this->input('phone');
        $age = $this->input('age');

        $this->merge([
            'phone' => is_string($phone) ? (PhoneNumber::normalize($phone) ?? $phone) : null,
            'age' => is_string($age) && preg_match('/^\p{Nd}+$/u', $age) ? PhoneNumber::digits($age) : $age,
        ]);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $rules = BookingService::BENEFICIARY_RULES;
        $rules['phone'][] = 'regex:'.PhoneNumber::validationPattern();
        $rules['email'] = BookingService::OPTIONAL_EMAIL_RULES;

        return $rules + [
            'service_id' => ['required', 'integer', 'min:1'],
            'starts_at' => ['required', 'date_format:Y-m-d\TH:i:sP'],
            'attested' => ['accepted'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.*' => 'اكتب الاسم، بحد أقصى 150 حرفًا.',
            'email.*' => 'اكتب بريدًا إلكترونيًا صحيحًا، أو اتركه فارغًا.',
            'phone.*' => 'اكتب رقم جوال صحيحًا، مثل 05XXXXXXXX.',
            'city.*' => 'اكتب المدينة، بحد أقصى 150 حرفًا.',
            'hospital.*' => 'اكتب اسم المستشفى، بحد أقصى 150 حرفًا.',
            'age.*' => 'اكتب العمر رقمًا صحيحًا بين 0 و130.',
            'gender.*' => 'اختر الجنس.',
            'service_id.*' => 'اختر الخدمة.',
            'starts_at.*' => 'اختر الموعد.',
            'attested.*' => 'أقرّ بأنك تحققت من هوية المستفيد ورقم جواله وأخذت موافقته على الحجز.',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function beneficiary(): array
    {
        return $this->safe()->only(array_keys(BookingService::BENEFICIARY_RULES));
    }
}
