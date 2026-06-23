<?php

namespace App\Modules\Payment\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validates a create-intent request for SoftPOS payments.
 */
class CreatePaymentIntentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, string>
     */
    public function rules(): array
    {
        return [
            'amount'   => 'required|numeric|min:100',
            'currency' => 'nullable|string|size:3',
        ];
    }
}
