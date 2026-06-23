<?php

namespace App\Modules\Savings\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use App\Modules\Savings\Enums\RoundingMode;

class UpdateBlocRoundRuleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'rounding_mode'  => ['nullable', Rule::enum(RoundingMode::class)],
            'rounding_value' => ['nullable', 'numeric', 'min:0'],
            'daily_cap'      => ['nullable', 'numeric', 'min:0'],
            'monthly_cap'    => ['nullable', 'numeric', 'min:0'],
        ];
    }
}
