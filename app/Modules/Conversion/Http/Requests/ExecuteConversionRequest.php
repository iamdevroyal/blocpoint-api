<?php

namespace App\Modules\Conversion\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validates a conversion execution request.
 *
 * POST /api/v1/conversions
 */
class ExecuteConversionRequest extends FormRequest
{
    /**
     * All authenticated agents may execute conversions.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Validation rules for executing a conversion.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'from_currency'   => ['required', 'string', 'size:3'],
            'to_currency'     => ['required', 'string', 'size:3', 'different:from_currency'],
            'amount'          => ['required', 'numeric', 'min:1'],
            'pin'             => ['required', 'string', 'digits:4'],
            'idempotency_key' => ['nullable', 'string', 'uuid'],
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
            'to_currency.different' => 'Source and destination currencies must be different.',
            'pin.digits'            => 'PIN must be exactly 4 digits.',
            'amount.min'            => 'Minimum conversion amount is 1.',
        ];
    }
}
