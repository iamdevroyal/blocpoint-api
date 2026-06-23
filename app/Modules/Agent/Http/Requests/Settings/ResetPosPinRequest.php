<?php

namespace App\Modules\Agent\Http\Requests\Settings;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validate POS PIN reset request.
 * Requires the current login PIN for authorisation before updating.
 */
class ResetPosPinRequest extends FormRequest
{
    public function authorize(): bool { return true; }

    /**
     * @return array<string, string>
     */
    public function rules(): array
    {
        return [
            'current_login_pin' => 'required|string|digits:4',
            'new_pos_pin'       => 'required|string|digits:4|confirmed',
            'new_pos_pin_confirmation' => 'required|string|digits:4',
        ];
    }
}
