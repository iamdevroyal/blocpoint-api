<?php

namespace App\Modules\Wallet\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validation and authorization for admin wallet adjustments.
 */
class AdjustWalletRequest extends FormRequest
{
    /**
     * Determine if the admin is authorized to make this request.
     *
     * Only super_admin or finance role should be able to adjust wallets.
     */
    public function authorize(): bool
    {
        $admin = $this->user('admin');

        if (!$admin) {
            return false;
        }

        return $admin->hasSuperAdminRole() || $admin->hasRole('finance');
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'direction' => ['required', 'string', 'in:credit,debit'],
            'amount'    => ['required', 'numeric', 'min:0.01'],
            'reason'    => ['required', 'string', 'max:255'],
        ];
    }
}


