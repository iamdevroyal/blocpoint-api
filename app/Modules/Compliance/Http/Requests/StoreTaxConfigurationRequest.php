<?php

namespace App\Modules\Compliance\Http\Requests;

use App\Modules\Admin\Models\AdminUser;
use Illuminate\Foundation\Http\FormRequest;

/**
 * StoreTaxConfigurationRequest — Validation for creating TaxConfiguration via admin APIs.
 */
class StoreTaxConfigurationRequest extends FormRequest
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
            'agent_id'              => ['required', 'uuid', 'exists:core.agents,id'],
            'tin'                   => ['nullable', 'string', 'max:50'],
            'business_registration' => ['nullable', 'string', 'max:100'],
            'filing_frequency'      => ['nullable', 'string', 'in:monthly,quarterly,annual'],
            'auto_remittance'       => ['nullable', 'boolean'],
            'notification_enabled'  => ['nullable', 'boolean'],
        ];
    }
}


