<?php

namespace App\Modules\Transaction\Services;

use App\Modules\Compliance\Services\TaxEngine;
use App\Modules\Ledger\Models\Account;
use App\Modules\Ledger\Services\LedgerService;
use App\Modules\Risk\Services\RiskService;
use App\Modules\Transaction\Events\TransactionCompleted;
use App\Modules\Transaction\Events\TransactionCreated;
use App\Modules\Transaction\Events\TransactionFailed;
use App\Modules\Transaction\Models\Transaction;
use App\Modules\Transaction\Repositories\TransactionRepositoryInterface;
use App\Modules\Wallet\Repositories\WalletRepositoryInterface;
use App\Modules\Agent\Models\Agent;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Orchestates the full transaction lifecycle:
 *   1. Create pending transaction
 *   2. Place wallet hold (debit) or pre-validate (credit)
 *   5. Fire domain events
 */
class TransactionService
{
    public function __construct(
        protected TransactionRepositoryInterface $transactionRepository,
        protected WalletRepositoryInterface      $walletRepository,
        protected LedgerService                  $ledgerService,
        protected RiskService                    $riskService,
        protected TaxEngine                      $taxEngine
    ) {}

    /**
     * Orchestrate a financial transaction from start to finish.
     *
     * @param  string        $agentId
     * @param  string        $walletId
     * @param  string        $type       One of Transaction::TYPE_* constants
     * @param  string        $direction  'debit' or 'credit'
     * @param  float         $amount
     * @param  float         $fee
     * @param  array         $metadata
     * @param  callable|null $processor  External API callback, receives Transaction, returns ['reference' => ...]
     * @return Transaction
     *
     * @throws \Exception
     */
    public function orchestrate(
        string    $agentId,
        string    $walletId,
        string    $type,
        string    $direction,
        float     $amount,
        float     $fee,
        array     $metadata = [],
        ?callable $processor = null
    ): Transaction {
        $reference   = 'TXN-' . Str::uuid()->toString();
        $totalAmount = $amount + $fee;

        // Pre-flight checks
        $agent = Agent::find($agentId);
        if ($agent) {
            if ($agent->status === 'suspended') {
                throw new InvalidArgumentException('Agent is suspended and cannot perform transactions.');
            }

            $riskScore = $this->riskService->scoreTransaction($agent, $amount, $metadata);
            if ($riskScore >= 80) {
                // Instantly block and alert
                $this->riskService->evaluateAndAlert($reference, $agent, $amount, $metadata);
                throw new InvalidArgumentException('Transaction blocked due to high risk score.');
            }
        }

        return DB::connection('core')->transaction(function () use (
            $agentId, $walletId, $type, $direction, $amount, $fee,
            $totalAmount, $metadata, $processor, $reference
        ) {
            // Fetch wallet to get currency
            $wallet = $this->walletRepository->find($walletId);
            $currency = $wallet ? strtoupper($wallet->currency) : 'NGN';

            // 1. Create pending transaction
            $transaction = $this->transactionRepository->create([
                'agent_id'       => $agentId,
                'wallet_id'      => $walletId,
                'reference'      => $reference,
                'type'           => $type,
                'direction'      => $direction,
                'amount'         => $amount,
                'fee'            => $fee,
                'total_amount'   => $totalAmount,
                'currency'       => $currency,
                'status'         => Transaction::STATUS_PENDING,
                'metadata'       => $metadata,
            ]);

            // Record initial state
            $this->transactionRepository->transition(
                $transaction,
                Transaction::STATUS_PENDING,
                'Transaction initiated'
            );

            event(new TransactionCreated($transaction));

            // 2a. Tax evaluation — must happen BEFORE wallet debit (fail-closed, PRD §17)
            $taxResult  = ['total_tax' => 0.0, 'event_ids' => [], 'vat' => 0.0, 'emtl' => 0.0];
            $taxAmount  = 0.0;

            if ($direction === Transaction::DIRECTION_DEBIT) {
                // Map transaction type to TaxEngine product type
                $productTypeMap = [
                    Transaction::TYPE_TRANSFER         => 'wallet_transfer',
                    Transaction::TYPE_BILL_PAYMENT     => 'bill_payment',
                    Transaction::TYPE_AIRTIME          => 'airtime_purchase',
                    Transaction::TYPE_DATA             => 'data_purchase',
                    Transaction::TYPE_TV               => 'tv_subscription',
                    Transaction::TYPE_STABLECOIN_BUY   => 'stablecoin_buy',
                    Transaction::TYPE_STABLECOIN_SELL  => 'stablecoin_sell',
                    Transaction::TYPE_CARD_CREATION    => 'card_creation',
                    Transaction::TYPE_CARD_FUNDING     => 'card_funding',
                    Transaction::TYPE_GIFT_CARD        => 'gift_card_purchase',
                    Transaction::TYPE_REMITTANCE       => 'remittance',
                ];

                $productType = $productTypeMap[$type] ?? $type;

                try {
                    $taxResult = $this->taxEngine->evaluate(
                        transactionId: $transaction->id,
                        agentId:       $agentId,
                        productType:   $productType,
                        principal:     $amount,
                        fee:           $fee,
                        currency:      $currency,
                    );

                    $taxAmount = $taxResult['total_tax'];

                    // Persist tax metadata on the transaction
                    $transaction->update([
                        'metadata' => array_merge($metadata, [
                            'tax_vat'       => $taxResult['vat'],
                            'tax_emtl'      => $taxResult['emtl'],
                            'tax_total'     => $taxAmount,
                            'tax_event_ids' => $taxResult['event_ids'],
                        ]),
                    ]);
                } catch (\Exception $e) {
                    Log::error('TaxEngine: evaluation failed — blocking transaction', [
                        'transaction_id' => $transaction->id,
                        'error'          => $e->getMessage(),
                    ]);
                    throw $e; // PRD §17: No transaction should bypass compliance engine
                }

            }

            // 2b. Validate and handle balance (include tax in total debit)
            if ($direction === Transaction::DIRECTION_DEBIT) {
                $totalDebit = $totalAmount + $taxAmount;
                // Place a hold on the wallet (principal + fee + tax)
                $this->walletRepository->debit($walletId, $totalDebit, "txn:{$reference}");
            }

            // 3. Run external processor if provided
            try {
                if ($processor) {
                    $externalResult = $processor($transaction);
                    $transaction->update([
                        'external_reference' => $externalResult['reference'] ?? null,
                    ]);
                }

                // 4. Credit on incoming transactions
                if ($direction === Transaction::DIRECTION_CREDIT) {
                    $this->walletRepository->credit($walletId, $amount, "txn:{$reference}");
                }

                // 5. Post balanced ledger entry
                $this->postLedgerEntry($transaction, $walletId, $direction, $amount, $fee, $taxAmount, $taxResult);

                // 6. Mark complete
                $this->transactionRepository->transition(
                    $transaction,
                    Transaction::STATUS_COMPLETED,
                    'Transaction completed successfully'
                );

                if (!empty($taxResult['event_ids'])) {
                   $this->taxEngine->reserveTaxEvents($taxResult['event_ids']);
                }

                event(new TransactionCompleted($transaction->fresh()));


                return $transaction->fresh();
            } catch (\Exception $e) {
                // Void assessed tax events if transaction fails before reserve (GAP-3)
                if (!empty($taxResult['event_ids'])) {
                    foreach ($taxResult['event_ids'] as $eventId) {
                        $this->taxEngine->voidTaxEvent($eventId);
                    }
                }

                // Reverse wallet debit on failure
                if ($direction === Transaction::DIRECTION_DEBIT) {
                    $this->walletRepository->credit($walletId, $totalDebit, "reversal:txn:{$reference}");
                }


                $this->transactionRepository->transition(
                    $transaction,
                    Transaction::STATUS_FAILED,
                    $e->getMessage()
                );

                event(new TransactionFailed($transaction->fresh(), $e->getMessage()));

                throw $e;
            }
        });
    }

    /**
     * Post a balanced double-entry ledger entry for the transaction.
     *
     * @param  Transaction $transaction
     * @param  string      $walletId
     * @param  string      $direction
     * @param  float       $amount
     * @param  float       $fee
     * @return void
     */
    private function postLedgerEntry(
        Transaction $transaction,
        string $walletId,
        string $direction,
        float $amount,
        float $fee,
        float $taxAmount = 0.0,
        array $taxResult = []
    ): void {
        $lines = [];
        $totalDebitAmount = $amount + $fee + $taxAmount;

        if ($direction === Transaction::DIRECTION_DEBIT) {
            $lines[] = [
                'account_code' => Account::CODE_AGENT_WALLET,
                'wallet_id'    => $walletId,
                'dr_cr'        => 'debit',
                'amount'       => $totalDebitAmount,
                'description'  => "Debit: {$transaction->type}",
            ];
            $lines[] = [
                'account_code' => Account::CODE_TRANSFER_OUT,
                'wallet_id'    => null,
                'dr_cr'        => 'credit',
                'amount'       => $amount,
                'description'  => "Settlement: {$transaction->type}",
            ];
            
            if ($fee > 0) {
                $lines[] = [
                    'account_code' => Account::CODE_FEE_INCOME,
                    'wallet_id'    => null,
                    'dr_cr'        => 'credit',
                    'amount'       => $fee,
                    'description'  => "Fee: {$transaction->type}",
                ];
            }

            // GAP-2: VAT and EMTL credit lines (PRD §10)
            if (($taxResult['vat'] ?? 0) > 0) {
                $lines[] = [
                    'account_code' => Account::CODE_VAT_PAYABLE,
                    'wallet_id'    => null,
                    'dr_cr'        => 'credit',
                    'amount'       => $taxResult['vat'],
                    'description'  => "VAT (7.5%): {$transaction->type}",
                ];
            }

            if (($taxResult['emtl'] ?? 0) > 0) {
                $lines[] = [
                    'account_code' => Account::CODE_EMTL_PAYABLE,
                    'wallet_id'    => null,
                    'dr_cr'        => 'credit',
                    'amount'       => $taxResult['emtl'],
                    'description'  => "EMTL: {$transaction->type}",
                ];
            }
        } else {

            // Credit direction
            $lines[] = [
                'account_code' => Account::CODE_TRANSFER_IN,
                'wallet_id'    => null,
                'dr_cr'        => 'debit',
                'amount'       => $amount,
                'description'  => "Inbound: {$transaction->type}",
            ];
            $lines[] = [
                'account_code' => Account::CODE_AGENT_WALLET,
                'wallet_id'    => $walletId,
                'dr_cr'        => 'credit',
                'amount'       => $amount,
                'description'  => "Credit: {$transaction->type}",
            ];
        }

        $this->ledgerService->postEntry(
            $transaction->type,
            $transaction->id,      // UUID — not reference string (postgres uuid column)
            $lines,
            "Transaction: {$transaction->type} - {$transaction->reference}",
            $transaction->id
        );
    }

    /**
     * Get paginated transaction history for an agent.
     * Page 1 is cached for 2 minutes (most frequently requested page).
     * Set $page > 1 to bypass cache and hit the DB directly.
     * Bust with bustTransactionCache() after any new transaction.
     *
     * @param  string $agentId
     * @param  int    $perPage
     * @param  int    $page
     * @return LengthAwarePaginator
     */
    public function getAgentHistory(string $agentId, int $perPage = 15, int $page = 1): LengthAwarePaginator
    {
        if ($page !== 1) {
            return $this->transactionRepository->getAgentHistory($agentId, $perPage);
        }

        return Cache::remember(
            "agent:{$agentId}:txns:p1:{$perPage}",
            120, // 2 minutes
            fn () => $this->transactionRepository->getAgentHistory($agentId, $perPage)
        );
    }

    /**
     * Bust the transaction history cache for an agent.
     * Call this after any new transaction is completed.
     *
     * @param  string $agentId
     * @return void
     */
    public function bustTransactionCache(string $agentId): void
    {
        Cache::forget("agent:{$agentId}:txns:p1:5");
        Cache::forget("agent:{$agentId}:txns:p1:15");
        Cache::forget("agent:{$agentId}:txns:p1:20");
    }

    /**
     * Filter transactions (admin or scoped).
     *
     * @param  array $filters
     * @param  int   $perPage
     * @return LengthAwarePaginator
     */
    public function filter(array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        return $this->transactionRepository->filter($filters, $perPage);
    }

    /**
     * Find a transaction by reference.
     *
     * @param  string $reference
     * @return Transaction|null
     */
    public function findByReference(string $reference): ?Transaction
    {
        return $this->transactionRepository->findByReference($reference);
    }
}
