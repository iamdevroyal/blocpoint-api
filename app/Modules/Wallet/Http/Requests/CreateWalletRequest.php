<?php

namespace App\Modules\Wallet\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validates a request to create a new wallet for the authenticated agent.
 *
 * Rules enforced:
 *  - currency must exist in the currencies reference table and be active
 *  - the agent must NOT already have a wallet in this currency (no duplicates)
 */
class CreateWalletRequest extends FormRequest
{
    /**
     * Only authenticated agents may create wallets.
     *
     * @return bool
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $agentId = $this->user()->id;

        return [
            'currency' => [
                'required',
                'string',
                'max:10',
                // Must be an active supported currency
                Rule::exists('core.currencies', 'currency_code')->where('is_active', true),
                // Must NOT already have a wallet in this currency
                Rule::unique('core.wallets', 'currency')->where('agent_id', $agentId),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'currency.exists' => 'This currency is not supported or is currently inactive.',
            'currency.unique' => 'You already have a wallet in this currency.',
        ];
    }
}
