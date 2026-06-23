<?php

namespace App\Modules\Savings\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;

/**
 * SavingsProductResource — single product config and rate.
 */
class SavingsProductResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'code'              => $this->code,
            'name'              => $this->name,
            'currency'          => $this->currency,
            'interest_rate'     => $this->interest_rate,
            'interest_rate_pct' => round($this->interest_rate * 100, 2) . '% p.a.',
            'accrual_frequency' => $this->accrual_frequency,
            'payout_frequency'  => $this->payout_frequency,
            'min_amount'        => $this->min_amount,
            'max_amount'        => $this->max_amount,
            'status'            => $this->status,
        ];
    }
}
