<?php

namespace App\Modules\Savings\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use App\Modules\Savings\Enums\RoundTriggerType;

class ToggleTriggerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'trigger_type' => ['required', Rule::enum(RoundTriggerType::class)],
        ];
    }
}
