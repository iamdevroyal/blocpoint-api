<?php

namespace App\Modules\Lending\Listeners;

use App\Modules\Lending\Events\LoanRepaymentInitiated;
use App\Modules\Lending\Repositories\LoanRepositoryInterface;
use App\Modules\Lending\Repositories\LoanRepaymentRepositoryInterface;
use App\Modules\Transaction\Models\Transaction;
use App\Modules\Transaction\Services\TransactionService;
use App\Modules\Wallet\Services\WalletService;
use Exception;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Log;

class ProcessRepaymentListener implements ShouldQueue
{
    public function __construct(
        protected TransactionService               $transactionService,
        protected WalletService                    $walletService,
        protected LoanRepositoryInterface          $loanRepository,
        protected LoanRepaymentRepositoryInterface $repaymentRepository
    ) {}

    public function handle(LoanRepaymentInitiated $event): void
    {
        $repayment = $event->repayment;
        $loan      = $event->loan;

        try {
            $wallet = $this->walletService->getOrCreateWallet($loan->agent_id);

            // Orchestrate the repayment as a debit from the agent's wallet
            $this->transactionService->orchestrate(
                agentId:   $loan->agent_id,
                walletId:  $wallet->id,
                type:      'loan_repayment',
                direction: 'debit',
                amount:    (float) $repayment->amount,
                fee:       0,
                metadata:  [
                    'loan_id'      => $loan->id,
                    'repayment_id' => $repayment->id,
                    'reason'       => 'Micro-Loan Repayment Deduction',
                ]
            );

            // Determine if the loan is fully repaid
            $paid = $loan->repayments()->where('status', 'completed')->sum('amount');
            if ($paid >= (float) $loan->total_repayable) {
                $this->loanRepository->updateStatus($loan, 'repaid');
            }

        } catch (Exception $e) {
            Log::error('ProcessRepaymentListener Failed', [
                'repayment_id' => $repayment->id,
                'error'        => $e->getMessage()
            ]);
            
            // Mark repayment as failed
            $repayment->update(['status' => 'failed']);
            
            throw $e; // Throwing allows Laravel Queue to retry or fail the job
        }
    }
}
