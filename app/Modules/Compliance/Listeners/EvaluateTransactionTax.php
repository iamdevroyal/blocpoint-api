<?php

namespace App\Modules\Compliance\Listeners;

use App\Modules\Compliance\Services\TaxEngine;
use App\Modules\Transaction\Events\TransactionCreated;
use App\Modules\Transaction\Models\Transaction;
use Illuminate\Support\Facades\Log;

/**
 * EvaluateTransactionTax — Listens for TransactionCreated events and runs tax evaluation.
 *
 * This listener is a safety-net integration point between the Transaction module
 * and the Compliance module. TaxEngine is called directly in TransactionService
 * before the wallet debit; this listener handles the async / event path.
 *
 * Idempotency guard: if the transaction already has tax_event_ids in its metadata
 * (written by TransactionService), this listener is a no-op to prevent
 * double evaluation.
 *
 * PRD §17: "No transaction should bypass compliance engine."
 */
class EvaluateTransactionTax
{
    /**
     * Map of Transaction::TYPE_* constants to TaxEngine product types.
     *
     * @var array<string, string>
     */
    private const PRODUCT_TYPE_MAP = [
        Transaction::TYPE_TRANSFER        => 'wallet_transfer',
        Transaction::TYPE_BILL_PAYMENT    => 'bill_payment',
        Transaction::TYPE_AIRTIME         => 'airtime_purchase',
        Transaction::TYPE_DATA            => 'data_purchase',
        Transaction::TYPE_TV              => 'tv_subscription',
        Transaction::TYPE_STABLECOIN_BUY  => 'stablecoin_buy',
        Transaction::TYPE_STABLECOIN_SELL => 'stablecoin_sell',
        Transaction::TYPE_CARD_CREATION   => 'card_creation',
        Transaction::TYPE_CARD_FUNDING    => 'card_funding',
        Transaction::TYPE_GIFT_CARD       => 'gift_card_purchase',
        Transaction::TYPE_REMITTANCE      => 'remittance',
    ];

    /**
     * @param  TaxEngine  $taxEngine
     */
    public function __construct(
        protected TaxEngine $taxEngine
    ) {}

    /**
     * Handle a TransactionCreated event.
     *
     * Evaluates VAT and EMTL for the transaction. Skips silently if:
     *  - Transaction is a CREDIT direction (no fee-level tax on incoming money)
     *  - Tax metadata is already present (idempotency guard)
     *  - Transaction type is not in the taxable product map
     *
     * @param  TransactionCreated  $event
     * @return void
     */
    public function handle(TransactionCreated $event): void
    {
        $transaction = $event->transaction;

        // ── Idempotency guard ─────────────────────────────────────────────────
        // If TaxEngine already ran inside TransactionService (sync path), skip.
        $metadata = $transaction->metadata ?? [];
        if (!empty($metadata['tax_event_ids'])) {
            Log::debug('EvaluateTransactionTax: tax already evaluated (sync path), skipping', [
                'transaction_id' => $transaction->id,
            ]);
            return;
        }

        // Only debit transactions incur fee-level taxes
        if ($transaction->direction !== Transaction::DIRECTION_DEBIT) {
            return;
        }

        $productType = self::PRODUCT_TYPE_MAP[$transaction->type] ?? null;

        if ($productType === null) {
            // Non-taxable transaction type — silently skip
            return;
        }

        $fee = (float) ($transaction->fee ?? 0);

        // Skip if fee is zero — no VAT/EMTL to assess
        if ($fee <= 0 && (float) ($transaction->amount ?? 0) < 10000) {
            return;
        }

        try {
            $result = $this->taxEngine->evaluate(
                transactionId: $transaction->id,
                agentId:       $transaction->agent_id,
                productType:   $productType,
                principal:     (float) $transaction->amount,
                fee:           $fee,
                currency:      $transaction->currency ?? 'NGN',
            );

            if (!empty($result['event_ids'])) {
                $this->taxEngine->reserveTaxEvents($result['event_ids']);
            }

            Log::info('EvaluateTransactionTax: tax evaluated via async listener', [
                'transaction_id' => $transaction->id,
                'vat'            => $result['vat'],
                'emtl'           => $result['emtl'],
                'total_tax'      => $result['total_tax'],
            ]);
        } catch (\Exception $e) {
            Log::error('EvaluateTransactionTax: tax evaluation failed in listener', [
                'transaction_id' => $transaction->id,
                'error'          => $e->getMessage(),
            ]);
            // Listener does not re-throw — TransactionService is fail-closed at origin
        }
    }
}
