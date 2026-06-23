<?php

namespace App\Modules\Stablecoin\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validates a buy stablecoin request.
 */
class BuyOrderRequest extends FormRequest
{
    public function authorize(): bool { return true; }

    public function rules(): array
    {
        return [
            'fiat_amount'      => 'required|numeric|min:100',
            'crypto_currency'  => 'required|string|in:USDT,USDC',
            'rfq_id'           => 'nullable|string',
            'wallet_address'   => 'nullable|string|max:200',
        ];
    }
}
