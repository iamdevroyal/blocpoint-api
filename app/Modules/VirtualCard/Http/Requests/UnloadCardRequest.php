<?php

namespace App\Modules\VirtualCard\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validate a card unload (withdrawal) request.
 *
 * `amount_cents` is the USD cents to withdraw from the card.
 * 100 cents = $1.00 USD minimum. Bridgecard will convert and credit
 * the equivalent NGN to the agent's wallet after webhook confirmation.
 */
class UnloadCardRequest extends FormRequest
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
            'amount_cents' => ['required', 'integer', 'min:100'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'amount_cents.min' => 'Minimum unload amount is 100 cents ($1.00).',
        ];
    }
}
