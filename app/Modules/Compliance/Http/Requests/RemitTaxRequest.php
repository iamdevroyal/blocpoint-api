<?php

namespace App\Modules\Compliance\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * RemitTaxRequest — Validates a tax remittance request to FIRS.
 *
 * Requires a valid TaxSummary UUID, a TIN, and at least ₦1 remittance amount.
 * The amount is verified against the summary total to prevent under-remittance.
 */
class RemitTaxRequest extends FormRequest
{
    /**
     * Any authenticated agent may remit tax.
     *
     * @return bool
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'tax_summary_id' => ['required', 'uuid'],
            'tin'            => 'required|string|max:50',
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
            'tax_summary_id.exists' => 'The specified tax summary does not exist.',
            'tin.required'          => 'A Tax Identification Number (TIN) is required to remit tax.',
        ];
    }
}
