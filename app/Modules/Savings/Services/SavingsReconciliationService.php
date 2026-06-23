<?php

namespace App\Modules\Savings\Services;

use App\Modules\Ledger\Models\Account;
use App\Modules\Ledger\Services\LedgerService;
use App\Modules\Savings\Enums\TransactionDirection;
use App\Modules\Savings\Models\SavingsTransaction;
use App\Modules\Transaction\Models\Transaction;
use App\Modules\Transaction\Repositories\TransactionRepositoryInterface;
use Illuminate\Support\Facades\Log;

/**
 * Savings Reconciliation Service
 *
 * Ensures every savings movement is dual-recorded in:
 *  1. `transactions` table (Transaction module — single source of truth)
 *  2. `ledger_entries` + `ledger_lines` (Ledger module — double-entry bookkeeping)
 *
 * The `savings_transactions` table retains product-level context
 * (vault balances before/after, goal_ref, plan_ref, trigger_type).
 *
 * Ledger account mapping:
 * ┌───────────────────────────────────────────────────────────────┐
 * │ Event              │ DR (debit)           │ CR (credit)        │
 * ├───────────────────────────────────────────────────────────────┤
 * │ Deposit            │ Agent Wallet (1000)  │ Savings Vault (6000)│
 * │ Withdrawal         │ Savings Vault (6000) │ Agent Wallet (1000)│
 * │ Interest credit    │ Interest Exp (6100)  │ Savings Vault (6000)│
 * │ Round-up capture   │ Agent Wallet (1000)  │ Savings Vault (6000)│
 * │ Maturity payout    │ Savings Vault (6000) │ Agent Wallet (1000)│
 * └───────────────────────────────────────────────────────────────┘
 */
class SavingsReconciliationService
{
    /** @var string Savings Vault Asset account code */
    private const CODE_SAVINGS_VAULT   = '6000';

    /** @var string Interest Expense account code */
    private const CODE_INTEREST_EXPENSE = '6100';

    /**
     * @param  TransactionRepositoryInterface $transactionRepository
     * @param  LedgerService                  $ledgerService
     */
    public function __construct(
        private readonly TransactionRepositoryInterface $transactionRepository,
        private readonly LedgerService                  $ledgerService,
    ) {}

    /**
     * Reconcile a completed SavingsTransaction into the Transaction module
     * and post the corresponding double-entry ledger record.
     *
     * This method is idempotent: if a Transaction row with the same
     * external_reference already exists, it is skipped.
     *
     * @param  SavingsTransaction $savingsTxn  The completed savings transaction
     * @param  string|null        $walletId    Agent's main wallet UUID (null for interest/internal ops)
     * @return Transaction|null   The canonical Transaction row, or null if already exists
     */
    public function reconcile(SavingsTransaction $savingsTxn, ?string $walletId = null): ?Transaction
    {
        // Idempotency guard — don't double-record
        $existing = $this->transactionRepository->findByReference($savingsTxn->transaction_ref);
        if ($existing) {
            Log::debug('SavingsReconciliation: skipping duplicate', [
                'ref' => $savingsTxn->transaction_ref,
            ]);
            return null;
        }

        $type      = $this->mapToTransactionType($savingsTxn->type);
        $direction = $savingsTxn->direction === 'credit'
            ? Transaction::DIRECTION_CREDIT
            : Transaction::DIRECTION_DEBIT;

        // Create the canonical transaction (no wallet debit here — already done by savings service)
        $transaction = $this->transactionRepository->create([
            'agent_id'           => $savingsTxn->agent_id,
            'wallet_id'          => $walletId ?? $savingsTxn->source_ref,
            'reference'          => $savingsTxn->transaction_ref,
            'external_reference' => $savingsTxn->id,           // links back to savings_transactions.id
            'type'               => $type,
            'direction'          => $direction,
            'amount'             => $savingsTxn->amount,
            'fee'                => 0.00,
            'total_amount'       => $savingsTxn->amount,
            'currency'           => 'NGN',
            'status'             => Transaction::STATUS_COMPLETED,
            'metadata'           => [
                'product_code'    => $savingsTxn->product_code,
                'vault_id'        => $savingsTxn->vault_id,
                'narration'       => $savingsTxn->narration,
                'source_type'     => $savingsTxn->source_type,
                'balance_before'  => $savingsTxn->balance_before,
                'balance_after'   => $savingsTxn->balance_after,
            ],
        ]);

        // Mark the transaction as completed state
        $this->transactionRepository->transition(
            $transaction,
            Transaction::STATUS_COMPLETED,
            "Savings: {$savingsTxn->type} — {$savingsTxn->narration}"
        );

        // Post the double-entry ledger record
        $this->postLedgerEntry($savingsTxn, $transaction, $walletId);

        Log::info('SavingsReconciliation: recorded', [
            'savings_ref'    => $savingsTxn->transaction_ref,
            'transaction_id' => $transaction->id,
            'type'           => $type,
        ]);

        return $transaction;
    }

    // ─── Ledger Entry Posting ────────────────────────────────────────────────

    /**
     * Post a balanced double-entry ledger record for the savings movement.
     *
     * @param  SavingsTransaction $savingsTxn
     * @param  Transaction        $transaction
     * @param  string|null        $walletId
     * @return void
     */
    private function postLedgerEntry(
        SavingsTransaction $savingsTxn,
        Transaction $transaction,
        ?string $walletId
    ): void {
        $amount       = (float) $savingsTxn->amount;
        $narration    = $savingsTxn->narration ?? 'Savings movement';
        $savingsType  = $savingsTxn->type;

        $lines = match ($savingsType) {
            // ── Funding (deposit) — wallet → savings vault
            'funding', 'round_up' => [
                [
                    'account_code' => Account::CODE_AGENT_WALLET,
                    'wallet_id'    => $walletId,
                    'dr_cr'        => 'debit',
                    'amount'       => $amount,
                    'description'  => "Savings deposit: {$narration}",
                ],
                [
                    'account_code' => self::CODE_SAVINGS_VAULT,
                    'wallet_id'    => null,
                    'dr_cr'        => 'credit',
                    'amount'       => $amount,
                    'description'  => "Savings vault credit: {$savingsTxn->product_code}",
                ],
            ],

            // ── Withdrawal / break / maturity payout — savings vault → wallet
            'withdrawal', 'maturity_payout' => [
                [
                    'account_code' => self::CODE_SAVINGS_VAULT,
                    'wallet_id'    => null,
                    'dr_cr'        => 'debit',
                    'amount'       => $amount,
                    'description'  => "Savings vault debit: {$narration}",
                ],
                [
                    'account_code' => Account::CODE_AGENT_WALLET,
                    'wallet_id'    => $walletId,
                    'dr_cr'        => 'credit',
                    'amount'       => $amount,
                    'description'  => "Savings payout credit: {$savingsTxn->product_code}",
                ],
            ],

            // ── Interest credit — interest expense → savings vault
            'interest' => [
                [
                    'account_code' => self::CODE_INTEREST_EXPENSE,
                    'wallet_id'    => null,
                    'dr_cr'        => 'debit',
                    'amount'       => $amount,
                    'description'  => "Interest paid: {$savingsTxn->product_code}",
                ],
                [
                    'account_code' => self::CODE_SAVINGS_VAULT,
                    'wallet_id'    => null,
                    'dr_cr'        => 'credit',
                    'amount'       => $amount,
                    'description'  => "Interest credited to vault: {$savingsTxn->product_code}",
                ],
            ],

            default => [],
        };

        if (empty($lines)) {
            Log::warning('SavingsReconciliation: no ledger lines for savings type', [
                'type'    => $savingsType,
                'savings_ref' => $savingsTxn->transaction_ref,
            ]);
            return;
        }

        try {
            $this->ledgerService->postEntry(
                'savings',
                $savingsTxn->transaction_ref,
                $lines,
                "Savings {$savingsType}: {$narration}",
                $transaction->id
            );
        } catch (\Throwable $e) {
            // Ledger failure must NOT roll back the already-persisted Transaction.
            // Log for reconciliation job to catch and retry.
            Log::error('SavingsReconciliation: ledger posting failed', [
                'savings_ref'    => $savingsTxn->transaction_ref,
                'transaction_id' => $transaction->id,
                'error'          => $e->getMessage(),
            ]);
        }
    }

    // ─── Type Mapping ────────────────────────────────────────────────────────

    /**
     * Map a savings_transactions.type value to the canonical Transaction::TYPE_* constant.
     *
     * @param  string $savingsType
     * @return string
     */
    private function mapToTransactionType(string $savingsType): string
    {
        return match ($savingsType) {
            'funding'         => Transaction::TYPE_SAVINGS_DEPOSIT,
            'withdrawal'      => Transaction::TYPE_SAVINGS_WITHDRAWAL,
            'interest'        => Transaction::TYPE_SAVINGS_INTEREST,
            'round_up'        => Transaction::TYPE_SAVINGS_ROUND_UP,
            'maturity_payout' => Transaction::TYPE_SAVINGS_MATURITY,
            default           => Transaction::TYPE_SAVINGS_DEPOSIT,
        };
    }
}
