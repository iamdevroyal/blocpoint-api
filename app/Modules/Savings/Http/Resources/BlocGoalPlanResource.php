<?php

namespace App\Modules\Savings\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;

/**
 * BlocGoalPlanResource — goal plan with progress information.
 */
class BlocGoalPlanResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id'                 => $this->id,
            'goal_ref'           => $this->goal_ref,
            'goal_name'          => $this->goal_name,
            'target_amount'      => $this->target_amount,
            'saved_amount'       => $this->saved_amount,
            'progress_pct'       => $this->progress_percentage,
            'target_date'        => $this->target_date?->toDateString(),
            'days_remaining'     => $this->target_date ? max(0, now()->diffInDays($this->target_date, false)) : null,
            'auto_save_enabled'  => $this->auto_save_enabled,
            'auto_save_rule'     => $this->auto_save_rule,
            'available_balance'  => $this->saved_amount, // For frontend consistency
            'paid_interest'      => $this->vault?->paid_interest ?? 0.00,
            'status'             => $this->status,
            'created_at'         => $this->created_at?->toISOString(),
        ];
    }
}
