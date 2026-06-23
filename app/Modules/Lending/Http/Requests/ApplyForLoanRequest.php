<?php

namespace App\Modules\Lending\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ApplyForLoanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'amount'      => ['required', 'numeric', 'min:10000', 'max:500000'],
            'tenure_days' => ['required', 'integer', 'min:7', 'max:90'],
        ];
    }
}
