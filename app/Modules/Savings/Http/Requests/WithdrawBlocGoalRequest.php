<?php

namespace App\Modules\Savings\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class WithdrawBlocGoalRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'goal_ref' => ['required', 'string', 'starts_with:BLG-'],
            'amount'   => ['required', 'numeric', 'min:' . config('savings.min_withdraw_amount', 100)],
        ];
    }
}
