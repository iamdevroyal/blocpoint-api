<?php

namespace App\Modules\Lending\Listeners;

use App\Modules\Lending\Events\LoanApproved;
use App\Modules\Transaction\Models\Transaction;
use App\Modules\Transaction\Services\TransactionService;
use App\Modules\Wallet\Services\WalletService;
use Exception;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Log;

class DisburseLoanListener implements ShouldQueue
{
    public function __construct(
        protected TransactionService $transactionService,
        protected WalletService      $walletService
    ) {}

    public function handle(LoanApproved $event): void
    {
        $loan = $event->loan;

        try {
            $wallet = $this->walletService->getOrCreateWallet($loan->agent_id);

            // Orchestrate loan disbursement as a credit to agent's wallet
            // Note: The Lending module itself manages the status of the Loan entity.
            // TransactionService manages the ledger footprint and balances.
            $this->transactionService->orchestrate(
                agentId:   $loan->agent_id,
                walletId:  $wallet->id,
                type:      'loan_disbursement',
                direction: 'credit',
                amount:    (float) $loan->amount,
                fee:       0,
                metadata:  [
                    'loan_id' => $loan->id,
                    'reason'  => 'Micro-Loan Disbursement',
                ]
            );

        } catch (Exception $e) {
            Log::error('DisburseLoanListener Failed', [
                'loan_id' => $loan->id,
                'error'   => $e->getMessage()
            ]);
            
            // Revert finding or status if needed, but orchestrator handles DB transactions.
            throw $e;
        }
    }
}
