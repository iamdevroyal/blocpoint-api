<?php

namespace App\Modules\Conversion\Services;

use App\Modules\Conversion\Models\ConversionTransaction;
use App\Modules\Ledger\Services\LedgerService;
use App\Modules\Transaction\Models\Transaction;
use App\Modules\Transaction\Repositories\TransactionRepositoryInterface;
use App\Modules\Wallet\Exceptions\InsufficientBalanceException;
use App\Modules\Wallet\Models\Wallet;
use App\Modules\Wallet\Repositories\WalletRepositoryInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Orchestrates fiat-to-fiat wallet conversions.
 *
 * Flow:
 *  1. getQuote() — returns locked rate, to_amount, fee (no state change)
 *  2. convert()  — idempotent, DB-transactional execution:
 *       a. Idempotency check (early return if key already used)
 *       b. Lock both wallets (pessimistic lock via lockForUpdate)
 *       c. Balance validation inside the lock
 *       d. Wallet debit / credit
 *       e. ConversionTransaction record persisted
 *       f. Two Transaction module rows (debit side + credit side)
 *       g. Balanced Ledger entry posted
 */
class ConversionService
{
    /** Conversion fee as decimal fraction, e.g. 0.005 = 0.5% */
    private float $feePercent;

    public function __construct(
        protected ExchangeRateService           $exchangeRateService,
        protected WalletRepositoryInterface     $walletRepository,
        protected TransactionRepositoryInterface $transactionRepository,
        protected LedgerService                 $ledgerService
    ) {
        $this->feePercent = (float) config('services.conversion.fee_percent', 0.005);
    }

    /**
     * Generate a conversion quote (no DB write).
     *
     * Returns the current exchange rate, the expected destination amount,
     * and the fee that will be charged in the source currency.
     *
     * @param  string $fromCurrency  Source currency code (e.g. 'NGN')
     * @param  string $toCurrency    Target currency code (e.g. 'KES')
     * @param  float  $fromAmount    Amount the agent wishes to convert (gross)
     * @return array{rate: float, from_amount: float, fee: float, fee_currency: string, net_send: float, to_amount: float}
     */
    public function getQuote(string $fromCurrency, string $toCurrency, float $fromAmount): array
    {
        $rate       = $this->exchangeRateService->getRate($fromCurrency, $toCurrency);
        // Fee is charged ON TOP of the principal — total wallet debit = principal + fee
        $fee        = round($fromAmount * $this->feePercent, 4);
        $totalDebit = round($fromAmount + $fee, 4);   // actual amount leaving source wallet
        $toAmount   = round($fromAmount * $rate, 4);  // full principal converted at rate

        return [
            'rate'          => $rate,
            'from_amount'   => $fromAmount,   // principal the user wants to convert
            'fee'           => $fee,          // fee charged separately on top
            'total_debit'   => $totalDebit,   // total leaving source wallet (principal + fee)
            'fee_currency'  => strtoupper($fromCurrency),
            'net_send'      => $fromAmount,   // full principal forwarded to FX (no deduction)
            'to_amount'     => $toAmount,     // amount credited to target wallet
            'from_currency' => strtoupper($fromCurrency),
            'to_currency'   => strtoupper($toCurrency),
        ];
    }

    /**
     * Execute an idempotent, atomic wallet-to-wallet conversion.
     *
     * Guarantees:
     *  - Second call with the same idempotency_key returns the original record (no double-debit)
     *  - Both wallets are locked for the duration of the DB transaction (no race condition)
     *  - Balance check happens inside the lock (no time-of-check / time-of-use gap)
     *  - Two Transaction rows are written (one debit, one credit) for transaction history
     *  - One balanced LedgerEntry is posted for audit / reconciliation
     *
     * @param  string      $agentId
     * @param  string      $fromCurrency
     * @param  string      $toCurrency
     * @param  float       $fromAmount       Gross amount to debit (fee is deducted from this)
     * @param  string|null $idempotencyKey   Client-supplied UUID for replay protection
     * @return ConversionTransaction
     *
     * @throws InsufficientBalanceException   If source wallet balance is insufficient
     * @throws \RuntimeException              If either wallet does not exist for this agent
     */
    public function convert(
        string  $agentId,
        string  $fromCurrency,
        string  $toCurrency,
        float   $fromAmount,
        ?string $idempotencyKey = null
    ): ConversionTransaction {
        $fromCurrency = strtoupper($fromCurrency);
        $toCurrency   = strtoupper($toCurrency);

        // 1. Idempotency pre-check (outside transaction — fast path, no lock needed)
        if ($idempotencyKey) {
            $existing = ConversionTransaction::on('core')
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            if ($existing) {
                return $existing;
            }
        }

        return DB::connection('core')->transaction(function () use (
            $agentId, $fromCurrency, $toCurrency, $fromAmount, $idempotencyKey
        ) {
            // 2. Idempotency check INSIDE transaction (handles race between parallel requests)
            if ($idempotencyKey) {
                $existing = ConversionTransaction::on('core')
                    ->where('idempotency_key', $idempotencyKey)
                    ->lockForUpdate()
                    ->first();

                if ($existing) {
                    return $existing;
                }
            }

            // 3. Lock BOTH wallets to prevent concurrent balance modifications
            $sourceWallet = Wallet::on('core')
                ->where('agent_id', $agentId)
                ->where('currency', $fromCurrency)
                ->lockForUpdate()
                ->first();

            $targetWallet = Wallet::on('core')
                ->where('agent_id', $agentId)
                ->where('currency', $toCurrency)
                ->lockForUpdate()
                ->first();

            if (!$sourceWallet) {
                throw new \RuntimeException("Source {$fromCurrency} wallet not found for this agent.");
            }
            if (!$targetWallet) {
                throw new \RuntimeException(
                    "Target {$toCurrency} wallet not found. Create a {$toCurrency} wallet first."
                );
            }

            // 4. Compute quote first (fee is deterministic/cached) so we can check total debit
            $quote      = $this->getQuote($fromCurrency, $toCurrency, $fromAmount);
            $totalDebit = round($fromAmount + $quote['fee'], 4); // principal + fee (on top)
            $reference  = 'BPC-' . strtoupper(Str::random(8));

            // 5. Balance check: agent must cover principal + fee (fee is NOT deducted from principal)
            if ((float) $sourceWallet->available_balance < $totalDebit) {
                throw new InsufficientBalanceException(
                    "Insufficient {$fromCurrency} balance. Available: {$sourceWallet->available_balance}, Required: {$totalDebit} (incl. {$quote['fee']} fee)"
                );
            }

            // 6. Execute wallet movements (principal + fee debited from source, full toAmount credited)
            $this->walletRepository->debit(
                $sourceWallet->id,
                $totalDebit,
                "Conversion to {$toCurrency} [{$reference}]"
            );

            $this->walletRepository->credit(
                $targetWallet->id,
                $quote['to_amount'],
                "Conversion from {$fromCurrency} [{$reference}]"
            );

            // 7. Persist ConversionTransaction record
            $conversion = ConversionTransaction::create([
                'agent_id'        => $agentId,
                'from_currency'   => $fromCurrency,
                'to_currency'     => $toCurrency,
                'from_amount'     => $fromAmount,
                'to_amount'       => $quote['to_amount'],
                'exchange_rate'   => $quote['rate'],
                'fee_amount'      => $quote['fee'],
                'fee_currency'    => $fromCurrency,
                'status'          => 'completed',
                'reference'       => $reference,
                'idempotency_key' => $idempotencyKey,
            ]);

            // 8. Record TWO Transaction module rows (one per wallet side)
            //    Both rows share the same reference so they're linkable in transaction history.

            // Debit side — source wallet (records the total wallet debit = principal + fee)
            $debitTxn = $this->transactionRepository->create([
                'agent_id'     => $agentId,
                'wallet_id'    => $sourceWallet->id,
                'reference'    => $reference,
                'type'         => Transaction::TYPE_CONVERSION,
                'direction'    => Transaction::DIRECTION_DEBIT,
                'amount'       => $fromAmount,          // principal being converted
                'fee'          => $quote['fee'],         // fee charged on top
                'total_amount' => $totalDebit,           // principal + fee (total wallet debit)
                'currency'     => $fromCurrency,
                'status'       => Transaction::STATUS_COMPLETED,
                'metadata'     => [
                    'conversion_id' => $conversion->id,
                    'pair'          => "{$fromCurrency}/{$toCurrency}",
                    'rate'          => $quote['rate'],
                    'to_amount'     => $quote['to_amount'],
                    'total_debit'   => $totalDebit,
                ],
            ]);

            // Credit side — target wallet
            $this->transactionRepository->create([
                'agent_id'     => $agentId,
                'wallet_id'    => $targetWallet->id,
                'reference'    => $reference . '-CR',
                'type'         => Transaction::TYPE_CONVERSION,
                'direction'    => Transaction::DIRECTION_CREDIT,
                'amount'       => $quote['to_amount'],
                'fee'          => 0,
                'total_amount' => $quote['to_amount'],
                'currency'     => $toCurrency,
                'status'       => Transaction::STATUS_COMPLETED,
                'metadata'     => [
                    'conversion_id' => $conversion->id,
                    'pair'          => "{$fromCurrency}/{$toCurrency}",
                    'rate'          => $quote['rate'],
                    'from_amount'   => $fromAmount,
                ],
            ]);

            // 9. Post balanced ledger entries.
            // IMPORTANT: correlation_id must be a UUID (postgres uuid column).
            // Pass principal as fromAmount — ledger will compute total debit (principal + fee) internally.
            $this->ledgerService->postConversionEntry(
                correlationId:  $conversion->id,
                sourceWalletId: $sourceWallet->id,
                targetWalletId: $targetWallet->id,
                fromAmount:     $fromAmount,           // principal (100)
                toAmount:       $quote['to_amount'],
                feeAmount:      $quote['fee'],
                txnId:          $debitTxn->id ?: null,
            );

            return $conversion;
        });
    }
}
