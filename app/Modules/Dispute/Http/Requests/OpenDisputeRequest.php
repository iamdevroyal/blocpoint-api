<?php

namespace App\Modules\Dispute\Http\Requests;

use App\Modules\Dispute\Models\Dispute;
use Illuminate\Foundation\Http\FormRequest;

class OpenDisputeRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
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
            'transaction_id' => ['required', 'uuid'],
            'dispute_type'   => ['required', 'string', 'in:' . implode(',', Dispute::TYPES)],
            'description'    => ['required', 'string', 'min:10', 'max:2000'],
            'attachments'    => ['nullable', 'array', 'max:5'],
            'attachments.*'  => ['url', 'max:500'],
        ];
    }
}
