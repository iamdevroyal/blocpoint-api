<?php

namespace App\Modules\Auth\Http\Requests;

use App\Modules\Auth\Http\Requests\Concerns\NormalizesPhoneNumber;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RegisterRequest extends FormRequest
{
    use NormalizesPhoneNumber;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'phone'           => ['required', 'string', 'regex:/^\+234[789][01]\d{8}$/',
                                   Rule::unique('core.agents', 'phone')],
            'otp_code'        => ['nullable', 'string', 'size:6', 'regex:/^\d{6}$/'],
            'otp_token'       => ['nullable', 'string', 'min:20'],
            'first_name'      => ['required', 'string', 'max:100'],
            'last_name'       => ['required', 'string', 'max:100'],
            'pin'             => ['required', 'string', 'size:4', 'regex:/^\d{4}$/', 'confirmed'],
            'pin_confirmation' => ['required', 'string'],
            'device_id'       => ['required', 'string', 'min:10'],
            'device_info'     => ['nullable', 'array'],
            'device_info.model'      => ['nullable', 'string', 'max:100'],
            'device_info.os_version' => ['nullable', 'string', 'max:50'],
            'referral_code'   => ['nullable', 'string', 'exists:core.agents,referral_code'],
        ];
    }

    /**
     * Get the error messages for the defined validation rules.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'phone.regex'    => 'Phone number must be a valid Nigerian number (e.g. 08012345678 or +2348012345678).',
            'phone.unique'   => 'This phone number is already registered.',
            'first_name.required' => 'First name is required.',
            'last_name.required'  => 'Last name is required.',
            'pin.size'       => 'PIN must be exactly 4 digits.',
            'pin.regex'      => 'PIN must contain only digits.',
            'pin.confirmed'  => 'PIN confirmation does not match.',
        ];
    }
}
