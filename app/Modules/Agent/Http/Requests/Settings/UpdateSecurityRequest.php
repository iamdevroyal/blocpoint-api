<?php

namespace App\Modules\Agent\Http\Requests\Settings;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validate security preference toggles.
 */
class UpdateSecurityRequest extends FormRequest
{
    public function authorize(): bool { return true; }

    /**
     * @return array<string, string>
     */
    public function rules(): array
    {
        return [
            'security_biometric_login' => 'sometimes|boolean',
            'security_biometric_txn'   => 'sometimes|boolean',
        ];
    }
}
