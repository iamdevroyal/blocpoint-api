<?php

namespace App\Modules\VirtualCard\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validate new virtual card creation request.
 *
 * The frontend collects:
 *   1. card_limit — the spending limit tier (500000 = $5k, 1000000 = $10k)
 *   2. pin + pin_confirmation — 4-digit PIN (AES-256 encrypted before calling Bridgecard)
 *   3. funding_amount_ngn — the NGN amount to immediately fund the card with
 *
 * Minimum funding per tier:
 *   - $5,000 limit → min $3.00 USD (minimum enforced in VirtualCardService::createCard)
 *   - $10,000 limit → min $4.00 USD (same)
 */
class CreateVirtualCardRequest extends FormRequest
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
            'card_limit'          => ['required', 'integer', 'in:500000,1000000'],
            'pin'                 => ['required', 'string', 'digits:4', 'confirmed'],
            'pin_confirmation'    => ['required', 'string', 'digits:4'],
            'funding_amount_ngn'  => ['required', 'numeric', 'min:100'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'card_limit.in'             => 'Card limit must be either 500000 ($5,000) or 1000000 ($10,000).',
            'pin.digits'                => 'PIN must be exactly 4 digits.',
            'pin.confirmed'             => 'PIN confirmation does not match.',
            'funding_amount_ngn.min'    => 'Minimum initial funding is ₦100.',
        ];
    }
}
