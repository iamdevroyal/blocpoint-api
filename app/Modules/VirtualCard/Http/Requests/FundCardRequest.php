<?php

namespace App\Modules\VirtualCard\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validate a card funding request.
 *
 * `amount_ngn` is the Naira amount to deduct from the agent's NGN wallet.
 * It will be converted to USD cents using the cached FX rate in VirtualCardService.
 */
class FundCardRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'amount_ngn' => ['required', 'numeric', 'min:100'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'amount_ngn.min' => 'Minimum funding amount is ₦100.',
        ];
    }
}
