<?php

namespace App\Modules\Savings\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class CreateBlocLockRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $minDays = config('savings.min_bloclock_tenure_days', 30);
        $maxDays = config('savings.max_bloclock_tenure_days', 365);
        $minAmount = config('savings.min_bloclock_amount', 1000);

        return [
            'amount'      => ['required', 'numeric', "min:{$minAmount}"],
            'tenure_days' => ['required', 'integer', "min:{$minDays}", "max:{$maxDays}"],
        ];
    }
}
