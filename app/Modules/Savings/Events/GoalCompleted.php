<?php

namespace App\Modules\Savings\Events;

use App\Modules\Savings\Models\BlocGoalPlan;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Fired when a BlocGoal plan reaches its target amount.
 */
class GoalCompleted
{
    use Dispatchable, SerializesModels;

    /**
     * @param  BlocGoalPlan $plan  The completed goal plan
     */
    public function __construct(
        public readonly BlocGoalPlan $plan,
    ) {}
}
