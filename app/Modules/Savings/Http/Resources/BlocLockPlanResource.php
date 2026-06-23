<?php

namespace App\Modules\Savings\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;

/**
 * BlocLockPlanResource — lock plan details including maturity countdown.
 */
class BlocLockPlanResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id'                => $this->id,
            'plan_ref'          => $this->plan_ref,
            'amount'            => $this->amount,
            'tenure_days'       => $this->tenure_days,
            'start_at'          => $this->start_at?->toISOString(),
            'matures_at'        => $this->matures_at?->toISOString(),
            'days_remaining'    => max(0, now()->diffInDays($this->matures_at, false)),
            'interest_rate'     => $this->interest_rate,
            'interest_rate_pct' => round($this->interest_rate * 100, 2) . '% p.a.',
            'expected_interest' => $this->expected_interest,
            'expected_payout'   => $this->amount + $this->expected_interest,
            'penalty_rule'      => $this->penalty_rule,
            'status'            => $this->status,
            'broken_at'         => $this->broken_at?->toISOString(),
        ];
    }
}
