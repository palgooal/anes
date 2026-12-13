<?php

namespace App\Http\Requests\Staff;

use App\PhoneNumber;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A new beneficiary account (DEC-AUTH-006): a patient, or a companion linked to a
 * patient by the patient's number.
 */
class StoreBeneficiaryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('manage-beneficiaries');
    }

    /**
     * Prepare the data for validation.
     */
    protected function prepareForValidation(): void
    {
        $this->merge([
            'phone' => PhoneNumber::normalize($this->input('phone'), $this->input('country')) ?? $this->input('phone'),
            'patient_phone' => $this->filled('patient_phone')
                ? (PhoneNumber::normalize($this->input('patient_phone'), $this->input('country')) ?? $this->input('patient_phone'))
                : null,
        ]);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:3', 'max:120'],
            'phone' => ['required', 'regex:'.PhoneNumber::validationPattern(), Rule::unique('users', 'phone')],
            'patient_phone' => ['nullable', 'regex:'.PhoneNumber::validationPattern(), 'different:phone'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'اكتب اسم المستفيد.',
            'name.min' => 'اكتب اسم المستفيد كاملاً.',
            'phone.required' => 'اكتب رقم الجوال، فرمز الدخول يُرسل إليه.',
            'phone.regex' => 'رقم الجوال غير صحيح. اكتبه هكذا 05XXXXXXXX، وتأكد من اختيار الدولة.',
            'phone.unique' => 'هذا الرقم مسجّل لحساب آخر.',
            'patient_phone.regex' => 'رقم المريض غير صحيح.',
            'patient_phone.different' => 'رقم المريض يختلف عن رقم المرافق.',
        ];
    }
}
