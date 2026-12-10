<?php

namespace App\Http\Requests\Staff;

use App\MeetingChannel;
use App\Models\Service;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;

/**
 * R12 PUT (ANIS-RTC-005-CONTRACTS 3.7): the new default, the value the page showed, and a
 * required reason. A refusal answers 422 in the contract's error shape. RtcChannelSetting
 * checks the permission again under lock.
 */
class UpdateMeetingSettingsRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $reason = $this->input('reason');

        $this->merge(['reason' => is_string($reason) ? Service::trimName($reason) : $reason]);
    }

    /**
     * @return array<string, array<mixed>>
     */
    public function rules(): array
    {
        return [
            'default_channel' => ['required', 'string', Rule::enum(MeetingChannel::class)],
            'expected_current' => ['required', 'string', Rule::enum(MeetingChannel::class)],
            'reason' => ['required', 'string', 'min:10', 'max:500'],
        ];
    }

    protected function failedValidation(Validator $validator): never
    {
        throw new HttpResponseException(response()->json([
            'error' => 'invalid',
            'message' => 'اختر وسيلة الاجتماع واكتب السبب، من ١٠ إلى ٥٠٠ حرف.',
            'fields' => array_keys($validator->errors()->messages()),
            'server_time' => now('UTC')->format('Y-m-d\TH:i:s.v\Z'),
        ], 422));
    }

    public function channel(): MeetingChannel
    {
        return MeetingChannel::from($this->validated('default_channel'));
    }

    public function expectedCurrent(): MeetingChannel
    {
        return MeetingChannel::from($this->validated('expected_current'));
    }
}
