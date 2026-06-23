<?php

namespace App\Modules\Stablecoin\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validates a sell stablecoin request.
 */
class SellOrderRequest extends FormRequest
{
    public function authorize(): bool { return true; }

    public function rules(): array
    {
        return [
            'fiat_amount'      => 'required|numeric|min:100',
            'crypto_currency'  => 'required|string|in:USDT,USDC',
            'crypto_amount'    => 'required|numeric|min:0.00000001',
            'vault_id'         => 'nullable|string',
            'network'          => 'nullable|string',
        ];
    }
}
