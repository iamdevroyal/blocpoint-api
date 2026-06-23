<?php

namespace App\Modules\GiftCard\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class PurchaseGiftCardRequest extends FormRequest
{
    /**
     * All authenticated agents can purchase gift cards.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Validation rules for purchasing a gift card.
     */
    public function rules(): array
    {
        return [
            'gift_card_id'  => ['required', 'uuid', 'exists:core.gift_cards,id'],
            'quantity'      => ['required', 'integer', 'min:1', 'max:10'],
            'custom_amount' => ['nullable', 'numeric', 'min:100'],
        ];
    }
}
