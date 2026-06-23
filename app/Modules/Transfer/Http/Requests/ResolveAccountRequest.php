<?php

namespace App\Modules\Transfer\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validates a NIP (external) account resolution request.
 */
class ResolveAccountRequest extends FormRequest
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
            'bank_code'      => 'required|string|size:3',
            'account_number' => 'required|string|size:10',
        ];
    }
}
