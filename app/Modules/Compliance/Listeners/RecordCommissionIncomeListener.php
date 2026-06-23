<?php

namespace App\Modules\Compliance\Listeners;

use App\Modules\Compliance\Services\TaxTrackingService;
use App\Modules\Transaction\Events\TransactionCompleted;

/**
 * RecordCommissionIncomeListener — Records commission/fees earned on completed transactions.
 *
 * Production intent:
 * - When a transaction completes and a non-zero fee was charged, we record it as taxable
 *   'commission' income for the agent.
 *
 * This keeps Compliance decoupled from Transaction internals while still receiving the
 * domain signal (TransactionCompleted).
 */
class RecordCommissionIncomeListener
{
    public function __construct(
        protected TaxTrackingService $trackingService
    ) {}

    /**
     * Record the transaction fee as taxable commission income.
     *
     * @param  TransactionCompleted  $event
     * @return void
     */
    public function handle(TransactionCompleted $event): void
    {
        $txn = $event->transaction;

        $fee = (float) $txn->fee;
        if ($fee <= 0) {
            return;
        }

        $this->trackingService->recordIncome(
            agentId:       $txn->agent_id,
            transactionId: $txn->id,
            incomeType:    'commission',
            amount:        $fee
        );
    }
}


