<?php

namespace App\Modules\Dispute\Http\Requests;

use App\Modules\Dispute\Models\Dispute;
use Illuminate\Foundation\Http\FormRequest;

class ResolveDisputeRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        // Admin authorization is handled by guards on the route
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'resolution'       => ['required', 'string', 'in:' . implode(',', Dispute::RESOLUTIONS)],
            'resolution_notes' => ['required', 'string', 'min:10', 'max:5000'],
        ];
    }
}
