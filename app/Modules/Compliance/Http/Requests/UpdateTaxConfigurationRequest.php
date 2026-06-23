<?php

namespace App\Modules\Compliance\Http\Requests;

use App\Modules\Admin\Models\AdminUser;
use Illuminate\Foundation\Http\FormRequest;

/**
 * UpdateTaxConfigurationRequest — Validation for updating TaxConfiguration via admin APIs.
 */
class UpdateTaxConfigurationRequest extends FormRequest
{
    /**
     * Determine if the admin is authorized to make this request.
     *
     * @return bool
     */
    public function authorize(): bool
    {
        /** @var AdminUser|null $admin */
        $admin = $this->user('admin');

        if ($admin === null) {
            return false;
        }

        return $admin->hasSuperAdminRole() || $admin->hasRole('finance') || $admin->can('compliance.manage');
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'tin'                   => ['sometimes', 'nullable', 'string', 'max:50'],
            'business_registration' => ['sometimes', 'nullable', 'string', 'max:100'],
            'filing_frequency'      => ['sometimes', 'string', 'in:monthly,quarterly,annual'],
            'auto_remittance'       => ['sometimes', 'boolean'],
            'notification_enabled'  => ['sometimes', 'boolean'],
        ];
    }
}


