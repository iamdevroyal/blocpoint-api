<?php

namespace App\Modules\Savings\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ToggleAutoSaveRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'goal_ref'                    => ['required', 'string', 'starts_with:BLG-'],
            'auto_save_rule'              => ['nullable', 'array'],
            'auto_save_rule.frequency'    => ['nullable', 'in:daily,weekly,monthly'],
            'auto_save_rule.amount'       => ['nullable', 'numeric', 'min:100'],
            'auto_save_rule.day_of_week'  => ['nullable', 'integer', 'min:0', 'max:6'],
            'auto_save_rule.day_of_month' => ['nullable', 'integer', 'min:1', 'max:28'],
        ];
    }
}
