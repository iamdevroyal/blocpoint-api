<?php

namespace App\Modules\Compliance\Listeners;

use App\Modules\Compliance\Services\TaxTrackingService;
use App\Modules\Wallet\Events\WalletAdjustmentPerformed;
use Illuminate\Support\Facades\Log;

/**
 * RecordWalletAdjustmentListener — records admin wallet credits as taxable income when appropriate.
 *
 * MVP behaviour:
 * - Only CREDIT adjustments are considered taxable income (type: 'manual_adjustment_credit').
 * - DEBIT adjustments are treated as corrections / clawbacks and are not taxed again.
 * - Downstream summaries (TaxSummary) are updated via the existing IncomeRecorded pipeline.
 */
class RecordWalletAdjustmentListener
{
    public function __construct(
        protected TaxTrackingService $trackingService
    ) {}

    /**
     * Handle the event.
     *
     * @param  WalletAdjustmentPerformed  $event
     * @return void
     */
    public function handle(WalletAdjustmentPerformed $event): void
    {
        try {
            if ($event->direction !== 'credit') {
                return;
            }

            $wallet = $event->wallet;
            $agentId = $wallet->agent_id;

            // We don't have a specific transaction ID for manual adjustments;
            // use the wallet ID as a synthetic reference for traceability.
            $transactionId = $wallet->id;

            $this->trackingService->recordIncome(
                agentId:       $agentId,
                transactionId: $transactionId,
                incomeType:    'manual_adjustment_credit',
                amount:        $event->amount,
            );
        } catch (\Throwable $e) {
            Log::error('RecordWalletAdjustmentListener failed', [
                'wallet_id' => $event->wallet->id,
                'admin_id'  => $event->adminId,
                'error'     => $e->getMessage(),
            ]);
        }
    }
}


