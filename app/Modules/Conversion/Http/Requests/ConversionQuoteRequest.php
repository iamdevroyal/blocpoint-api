<?php

namespace App\Modules\Conversion\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validates a conversion quote request.
 *
 * GET /api/v1/conversions/quote?from=NGN&to=KES&amount=5000
 */
class ConversionQuoteRequest extends FormRequest
{
    /**
     * All authenticated agents may request quotes.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Validation rules for the quote query parameters.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'from'   => ['required', 'string', 'size:3'],
            'to'     => ['required', 'string', 'size:3', 'different:from'],
            'amount' => ['required', 'numeric', 'min:1'],
        ];
    }

    /**
     * Custom error messages.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'to.different' => 'Source and destination currencies must be different.',
            'amount.min'   => 'Minimum conversion amount is 1 unit of the source currency.',
        ];
    }
}
