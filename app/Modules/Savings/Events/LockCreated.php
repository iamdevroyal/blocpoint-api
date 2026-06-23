<?php

namespace App\Modules\Savings\Events;

use App\Modules\Savings\Models\BlocLockPlan;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Fired when a new BlocLock plan is successfully created.
 */
class LockCreated
{
    use Dispatchable, SerializesModels;

    /**
     * @param  BlocLockPlan $plan  The newly created lock plan
     */
    public function __construct(
        public readonly BlocLockPlan $plan,
    ) {}
}
