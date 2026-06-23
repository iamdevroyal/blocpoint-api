<?php

namespace App\Modules\Dispute\Services;

use App\Modules\Dispute\Models\Dispute;
use App\Modules\Transaction\Services\TransactionService;
use App\Modules\Wallet\Repositories\WalletRepositoryInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * RefundService — credits the agent's wallet when a dispute is resolved as 'refunded'.
 *
 * Uses TransactionService to post a balanced double-entry ledger record
 * and properly reflect the refund in the agent's transaction history.
 */
class RefundService
{
    /**
     * @param  TransactionService         $transactionService
     * @param  WalletRepositoryInterface  $walletRepository
     */
    public function __construct(
        protected TransactionService $transactionService,
        protected WalletRepositoryInterface $walletRepository
    ) {
    }

    /**
     * Process a wallet refund for a resolved dispute.
     *
     * Fetches the disputed transaction amount and credits the agent's NGN
     * wallet. Runs inside a DB transaction for atomicity.
     *
     * @param  Dispute  $dispute
     * @return void
     */
    public function processRefund(Dispute $dispute): void
    {
        try {
            DB::connection('core')->transaction(function () use ($dispute) {
                // Fetch the disputed transaction and its associated wallet's currency
                $transaction = DB::connection('core')
                    ->table('transactions')
                    ->join('wallets', 'transactions.wallet_id', '=', 'wallets.id')
                    ->select([
                        'transactions.id',
                        'transactions.amount',
                        'wallets.currency',
                        'transactions.agent_id'
                    ])
                    ->where('transactions.id', $dispute->transaction_id)
                    ->first();

                if (!$transaction) {
                    Log::error('RefundService: transaction not found for dispute', [
                        'dispute_id'     => $dispute->id,
                        'transaction_id' => $dispute->transaction_id,
                    ]);
                    return;
                }

                // Get the agent's wallet
                $wallet = $this->walletRepository->findForUpdate($transaction->agent_id, $transaction->currency);

                if (!$wallet) {
                    throw new \Exception("Wallet not found for dispute {$dispute->id}");
                }

                // Credit the wallet with the disputed amount via TransactionService
                // This ensures a double-entry ledger record and transaction history.
                $refundAmount = (float) $transaction->amount;
                
                $this->transactionService->orchestrate(
                    agentId: $transaction->agent_id,
                    walletId: $wallet->id,
                    type: 'refund',
                    direction: 'credit',
                    amount: $refundAmount,
                    fee: 0,
                    metadata: [
                        'dispute_id' => $dispute->id,
                        'original_transaction_id' => $dispute->transaction_id,
                        'reason' => 'Dispute resolved as refunded'
                    ]
                );

                Log::info('RefundService: refund credited to agent wallet via TransactionService', [
                    'dispute_id'     => $dispute->id,
                    'agent_id'       => $transaction->agent_id,
                    'wallet_id'      => $wallet->id,
                    'amount'         => $refundAmount,
                    'currency'       => $transaction->currency,
                ]);
            });
        } catch (\Throwable $e) {
            // Log but do not rethrow — refund failure is handled by ops
            // The dispute is already marked as resolved; manual review needed
            Log::error('RefundService: refund failed', [
                'dispute_id' => $dispute->id,
                'error'      => $e->getMessage(),
            ]);
        }
    }
}
