<?php

namespace App\Modules\Savings\Events;

use App\Modules\Savings\Models\BlocLockPlan;
use App\Modules\Savings\Models\SavingsTransaction;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Fired when a BlocLock plan reaches maturity and principal + interest is paid out.
 */
class LockMatured
{
    use Dispatchable, SerializesModels;

    /**
     * @param  BlocLockPlan       $plan         The matured lock plan
     * @param  SavingsTransaction $transaction  The payout transaction
     */
    public function __construct(
        public readonly BlocLockPlan $plan,
        public readonly SavingsTransaction $transaction,
    ) {}
}
