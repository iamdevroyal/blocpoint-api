<?php

namespace App\Modules\Reporting\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class GenerateReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'type' => 'required|string|in:settlement,transactions,transfers,lending,gift_cards,stablecoins,performance',
            'start_date' => 'nullable|date',
            'end_date' => 'nullable|date|after_or_equal:start_date',
            // Optional filters encoded into parameters; interpretation is type-specific
            'agent_id' => 'nullable|uuid',
            'status' => 'nullable|string|max:50',
            'product' => 'nullable|string|max:50',
            'min_amount' => 'nullable|numeric|min:0',
            'max_amount' => 'nullable|numeric|min:0',
        ];
    }
}
