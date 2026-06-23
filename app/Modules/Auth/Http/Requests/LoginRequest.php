<?php

namespace App\Modules\Auth\Http\Requests;

use App\Modules\Auth\Http\Requests\Concerns\NormalizesPhoneNumber;
use Illuminate\Foundation\Http\FormRequest;

class LoginRequest extends FormRequest
{
    use NormalizesPhoneNumber;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'phone'                  => ['required', 'string', 'regex:/^\+234[789][01]\d{8}$/'],
            'pin'                    => ['required', 'string', 'size:4', 'regex:/^\d{4}$/'],
            'device_id'              => ['required', 'string', 'min:10'],
            'device_info'            => ['nullable', 'array'],
            'device_info.model'      => ['nullable', 'string', 'max:100'],
            'device_info.os_version' => ['nullable', 'string', 'max:50'],
            'integrity_token'        => ['nullable', 'string'],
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
            'phone.regex' => 'Phone number must be a valid Nigerian number (e.g. 08012345678 or +2348012345678).',
            'pin.size'    => 'PIN must be exactly 4 digits.',
            'pin.regex'   => 'PIN must contain only digits.',
        ];
    }
}
