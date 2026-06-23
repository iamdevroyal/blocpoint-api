<?php

namespace App\Modules\Savings\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class CreateBlocGoalRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'goal_name'      => ['required', 'string', 'max:100'],
            'target_amount'  => ['required', 'numeric', 'min:100'],
            'target_date'    => ['nullable', 'date', 'after:today'],
            'auto_save_enabled' => ['nullable', 'boolean'],
            'auto_save_rule' => ['nullable', 'array'],
            'auto_save_rule.frequency'    => ['required_with:auto_save_rule', 'in:daily,weekly,monthly'],
            'auto_save_rule.amount'       => ['required_with:auto_save_rule', 'numeric', 'min:100'],
            'auto_save_rule.day_of_week'  => ['nullable', 'integer', 'min:0', 'max:6'],
            'auto_save_rule.day_of_month' => ['nullable', 'integer', 'min:1', 'max:28'],
        ];
    }
}
