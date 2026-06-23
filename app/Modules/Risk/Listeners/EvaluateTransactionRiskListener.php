<?php

namespace App\Modules\Risk\Listeners;

use App\Modules\Transaction\Events\TransactionCreated;
use App\Modules\Risk\Services\RiskService;
use App\Modules\Transaction\Repositories\TransactionRepositoryInterface;
use Illuminate\Contracts\Queue\ShouldQueue;

class EvaluateTransactionRiskListener implements ShouldQueue
{
    /**
     * Create the event listener.
     */
    public function __construct(
        protected RiskService $riskService,
        protected TransactionRepositoryInterface $transactionRepository
    ) {}

    /**
     * Handle the event.
     */
    public function handle(TransactionCreated $event): void
    {
        $transaction = $event->transaction;
        $agent = $transaction->agent;

        // Skip internal/system transactions where agent might be null or system
        if (!$agent) {
            return;
        }

        $metadata = $transaction->metadata ?? [];
        // Enrich metadata with transaction type so rules can scope to channels
        $metadata['type'] = $transaction->type;
        
        $score = $this->riskService->evaluateAndAlert(
            $transaction->id,
            $agent,
            $transaction->amount,
            $metadata
        );

        // If risk is extremely high (above 80), automatically fail the pending transaction
        if ($score >= 80 && $transaction->status === 'pending') {
            $this->transactionRepository->transition($transaction, 'failed', 'Blocked by Risk Engine. High risk score.');
        }
    }
}
