<?php

namespace App\Modules\Compliance\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * UpdateTaxSettingsRequest — Validates changes to an agent's tax configuration.
 */
class UpdateTaxSettingsRequest extends FormRequest
{
    /**
     * Any authenticated agent may update their own settings.
     *
     * @return bool
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'tin'                  => 'nullable|string|max:50',
            'business_registration' => 'nullable|string|max:100',
            'filing_frequency'     => ['nullable', Rule::in(['monthly', 'quarterly', 'annual'])],
            'auto_remittance'      => 'nullable|boolean',
            'notification_enabled' => 'nullable|boolean',
        ];
    }

    /**
     * Custom error messages.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'filing_frequency.in' => 'Filing frequency must be monthly, quarterly, or annual.',
        ];
    }
}
