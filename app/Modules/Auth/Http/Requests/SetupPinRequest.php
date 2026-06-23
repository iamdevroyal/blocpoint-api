<?php

namespace App\Modules\Auth\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SetupPinRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'phone' => ['required', 'string', 'regex:/^(\\+234|0)[789][01]\\d{8}$/', 'unique:core.agents,phone'],
            'otp_code' => ['nullable', 'string', 'size:6', 'regex:/^\\d{6}$/'],
            'otp_token' => ['nullable', 'string', 'min:20'],
            'pin' => ['required', 'string', 'size:4', 'regex:/^\\d{4}$/', 'confirmed'],
            'pin_confirmation' => ['required', 'string'],
            'device_id' => ['required', 'string', 'min:10'],
            'device_info' => ['nullable', 'array'],
            'device_info.model' => ['nullable', 'string', 'max:100'],
            'device_info.os_version' => ['nullable', 'string', 'max:50'],
        ];
    }
}


