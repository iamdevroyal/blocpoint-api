<?php

namespace App\Modules\Savings\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use App\Modules\Savings\Enums\RoundingMode;

class CreateBlocRoundRuleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'rounding_mode'  => ['required', Rule::enum(RoundingMode::class)],
            'rounding_value' => ['required', 'numeric', 'min:0'],
            'daily_cap'      => ['nullable', 'numeric', 'min:0'],
            'monthly_cap'    => ['nullable', 'numeric', 'min:0'],
        ];
    }
}
