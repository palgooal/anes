<?php

namespace App\Http\Requests;

use App\PhoneNumber;
use App\Services\Booking\BookingService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Messages per field for the booking form. The rules are BookingService's own, which
 * checks them again for every caller.
 */
class StartBookingRequest extends FormRequest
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

        return $rules + [
            'service_id' => ['required', 'integer', 'min:1'],
            'starts_at' => ['required', 'date_format:Y-m-d\TH:i:sP'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.*' => 'اكتب الاسم، بحد أقصى 150 حرفًا.',
            'email.*' => 'اكتب بريدًا إلكترونيًا صحيحًا.',
            'phone.*' => 'اكتب رقم جوال صحيحًا، مثل 05XXXXXXXX.',
            'city.*' => 'اكتب المدينة، بحد أقصى 150 حرفًا.',
            'hospital.*' => 'اكتب اسم المستشفى، بحد أقصى 150 حرفًا.',
            'age.*' => 'اكتب العمر رقمًا صحيحًا بين 0 و130.',
            'gender.*' => 'اختر الجنس.',
            'service_id.*' => 'اختر الخدمة.',
            'starts_at.*' => 'اختر الموعد.',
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
