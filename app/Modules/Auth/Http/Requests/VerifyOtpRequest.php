<?php

namespace App\Modules\Auth\Http\Requests;

use App\Modules\Auth\Http\Requests\Concerns\NormalizesPhoneNumber;
use Illuminate\Foundation\Http\FormRequest;

class VerifyOtpRequest extends FormRequest
{
    use NormalizesPhoneNumber;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'phone'   => ['required', 'string', 'regex:/^\+234[789][01]\d{8}$/'],
            'code'    => ['required', 'string', 'size:6', 'regex:/^\d{6}$/'],
            'purpose' => ['nullable', 'string', 'in:register,reset_pin'],
        ];
    }
}


