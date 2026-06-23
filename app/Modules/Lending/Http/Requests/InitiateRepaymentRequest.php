<?php

namespace App\Modules\Lending\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class InitiateRepaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'amount' => ['required', 'numeric', 'min:1'],
        ];
    }
}
