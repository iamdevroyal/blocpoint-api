<?php

namespace App\Modules\Transfer\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validates a resolve-internal recipient request.
 */
class ResolveInternalRequest extends FormRequest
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
            'identifier' => 'required|string|min:5|max:100',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'identifier.required' => 'Phone number or email is required.',
        ];
    }
}
