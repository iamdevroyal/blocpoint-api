<?php

namespace App\Modules\Transfer\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class TransferRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'bank_code' => 'required|string|size:3',
            'bank_name' => 'nullable|string',
            'account_number' => 'required|string|size:10',
            'account_name' => 'required|string',
            'amount' => 'required|numeric|min:100',
            'fee' => 'nullable|numeric|min:0',
            'narration' => 'nullable|string|max:255',
        ];
    }
}
