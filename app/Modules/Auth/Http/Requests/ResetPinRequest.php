<?php

namespace App\Modules\Auth\Http\Requests;

use App\Modules\Auth\Http\Requests\Concerns\NormalizesPhoneNumber;
use Illuminate\Foundation\Http\FormRequest;

class ResetPinRequest extends FormRequest
{
    use NormalizesPhoneNumber;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'phone'                => ['required', 'string'],
            'otp_token'            => ['required', 'string'],
            'new_pin'              => ['required', 'string', 'size:4', 'regex:/^\d{4}$/', 'confirmed'],
            'new_pin_confirmation' => ['required', 'string'],
        ];
    }
}
