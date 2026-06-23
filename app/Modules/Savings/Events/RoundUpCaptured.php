<?php

namespace App\Modules\Savings\Events;

use App\Modules\Savings\Models\SavingsTransaction;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Fired when a BlocRound round-up is successfully captured and saved.
 */
class RoundUpCaptured
{
    use Dispatchable, SerializesModels;

    /**
     * @param  SavingsTransaction $transaction  The round-up transaction record
     * @param  float              $sourceAmount The original transaction amount that triggered the round-up
     * @param  string             $triggerType  e.g. 'transfer_out', 'bill_payment'
     */
    public function __construct(
        public readonly SavingsTransaction $transaction,
        public readonly float $sourceAmount,
        public readonly string $triggerType,
    ) {}
}
