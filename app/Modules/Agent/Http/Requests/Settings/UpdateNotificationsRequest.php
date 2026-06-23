<?php

namespace App\Modules\Agent\Http\Requests\Settings;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validate notification preference toggles.
 */
class UpdateNotificationsRequest extends FormRequest
{
    public function authorize(): bool { return true; }

    /**
     * @return array<string, string>
     */
    public function rules(): array
    {
        return [
            'notif_push'      => 'sometimes|boolean',
            'notif_email'     => 'sometimes|boolean',
            'notif_sms'       => 'sometimes|boolean',
            'notif_marketing' => 'sometimes|boolean',
        ];
    }
}
