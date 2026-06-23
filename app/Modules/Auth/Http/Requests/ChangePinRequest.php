<?php

namespace App\Modules\Auth\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ChangePinRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'old_pin' => ['required', 'string', 'size:4', 'regex:/^\\d{4}$/'],
            'new_pin' => ['required', 'string', 'size:4', 'regex:/^\\d{4}$/', 'confirmed', 'different:old_pin'],
            'new_pin_confirmation' => ['required', 'string'],
        ];
    }
}


