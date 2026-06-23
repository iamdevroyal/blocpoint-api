<?php

namespace App\Modules\Agent\Http\Requests\Settings;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validate tax compliance settings.
 */
class UpdateTaxRequest extends FormRequest
{
    public function authorize(): bool { return true; }

    /**
     * @return array<string, string>
     */
    public function rules(): array
    {
        return [
            'tax_tin'             => 'sometimes|nullable|string|digits_between:10,12',
            'tax_auto_remittance' => 'sometimes|boolean',
        ];
    }
}
