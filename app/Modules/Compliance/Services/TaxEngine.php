<?php

namespace App\Modules\Compliance\Services;

use App\Modules\Compliance\Models\TaxEvent;
use App\Modules\Compliance\Repositories\TaxRepositoryInterface;
use Illuminate\Support\Facades\Log;

/**
 * TaxEngine — Unified tax evaluator for Blocpoint transactions.
 *
 * This is the single entry point for all compliance tax logic.
 * Any module (Wallet, Stablecoin, VirtualCard, BillPayment) calls
 * TaxEngine::evaluate() before committing a transaction.
 *
 * Architecture:
 *   - VatCalculator   → 7.5% on service fees
 *   - EmtlCalculator  → ₦50 flat on qualifying transfers
 *   - Both can apply simultaneously to one transaction
 *
 * PRD §8 Workflow:
 *   1. Pricing engine sends fee & principal to TaxEngine
 *   2. TaxEngine classifies and evaluates
 *   3. TaxEvent rows are written to the tax_events ledger
 *   4. Wallet module debits (principal + fee + VAT + EMTL) atomically
 *
 * PRD §17 Failure Rule:
 *   If tax evaluation fails, the exception propagates and the calling
 *   transaction MUST be blocked.
 */
class TaxEngine
{
    /**
     * @param  VatCalculator          $vat
     * @param  EmtlCalculator         $emtl
     * @param  TaxRepositoryInterface $repository
     */
    public function __construct(
        protected VatCalculator          $vat,
        protected EmtlCalculator         $emtl,
        protected TaxRepositoryInterface $repository,
    ) {}

    /**
     * Evaluate all applicable taxes for a pending transaction.
     *
     * Computes VAT and EMTL based on the product type, fee, and principal.
     * Writes TaxEvent rows for each applicable tax.
     *
     * Returns a structured breakdown for use by the calling module when
     * computing the total debit amount for the agent's wallet.
     *
     * Example return:
     * [
     *   'vat'        => 1.50,
     *   'emtl'       => 0.00,
     *   'total_tax'  => 1.50,
     *   'breakdown'  => [
     *     ['tax_type'=>'vat', 'tax_base'=>20.00, 'tax_rate'=>0.075, 'tax_amount'=>1.50],
     *   ],
     *   'event_ids'  => ['uuid-of-tax-event'],
     * ]
     *
     * @param  string  $transactionId  UUID of the parent transaction
     * @param  string  $agentId        UUID of the agent initiating the transaction
     * @param  string  $productType    e.g. wallet_transfer, card_creation
     * @param  float   $principal      The transfer/purchase amount in NGN
     * @param  float   $fee            The service fee in NGN
     * @param  string  $currency       Currency code (currently only NGN supported)
     * @return array{vat: float, emtl: float, total_tax: float, breakdown: array, event_ids: array}
     */
    public function evaluate(
        string $transactionId,
        string $agentId,
        string $productType,
        float  $principal,
        float  $fee,
        string $currency = 'NGN'
    ): array {
        $vatAmount  = 0.0;
        $emtlAmount = 0.0;
        $breakdown  = [];
        $eventIds   = [];

        // ── VAT on service fee ────────────────────────────────────────────────
        if ($this->vat->applies($productType, $fee)) {
            $vatAmount = $this->vat->calculate($fee);

            $vatEvent = $this->repository->createTaxEvent([
                'transaction_id' => $transactionId,
                'agent_id'       => $agentId,
                'tax_type'       => TaxEvent::TYPE_VAT,
                'tax_base'       => $fee,
                'tax_rate'       => $this->vat->getRate(),
                'tax_amount'     => $vatAmount,
                'status'         => TaxEvent::STATUS_ASSESSED,
            ]);

            $breakdown[] = [
                'tax_type'   => TaxEvent::TYPE_VAT,
                'tax_base'   => $fee,
                'tax_rate'   => $this->vat->getRate(),
                'tax_amount' => $vatAmount,
                'event_id'   => $vatEvent->id,
            ];

            $eventIds[] = $vatEvent->id;

            Log::info('TaxEngine: VAT assessed', [
                'transaction_id' => $transactionId,
                'agent_id'       => $agentId,
                'fee'            => $fee,
                'vat'            => $vatAmount,
            ]);
        }

        // ── EMTL on qualifying transfer ────────────────────────────────────────
        if ($this->emtl->applies($productType, $principal)) {
            $emtlAmount = $this->emtl->calculate();

            $emtlEvent = $this->repository->createTaxEvent([
                'transaction_id' => $transactionId,
                'agent_id'       => $agentId,
                'tax_type'       => TaxEvent::TYPE_EMTL,
                'tax_base'       => $principal,
                'tax_rate'       => 0,  // Flat levy — not a percentage
                'tax_amount'     => $emtlAmount,
                'status'         => TaxEvent::STATUS_ASSESSED,
            ]);

            $breakdown[] = [
                'tax_type'   => TaxEvent::TYPE_EMTL,
                'tax_base'   => $principal,
                'tax_rate'   => 0,
                'tax_amount' => $emtlAmount,
                'event_id'   => $emtlEvent->id,
            ];

            $eventIds[] = $emtlEvent->id;

            Log::info('TaxEngine: EMTL assessed', [
                'transaction_id' => $transactionId,
                'agent_id'       => $agentId,
                'principal'      => $principal,
                'emtl'           => $emtlAmount,
            ]);
        }

        $totalTax = round($vatAmount + $emtlAmount, 2);

        return [
            'vat'       => $vatAmount,
            'emtl'      => $emtlAmount,
            'total_tax' => $totalTax,
            'breakdown' => $breakdown,
            'event_ids' => $eventIds,
        ];
    }

    /**
     * Reserve tax amounts after a transaction is committed.
     *
     * Marks each TaxEvent as 'reserved' and creates a TaxReservation row.
     * Called immediately after the wallet debit succeeds.
     *
     * @param  array<string>  $eventIds  UUIDs returned from evaluate()
     * @return void
     */
    public function reserveTaxEvents(array $eventIds): void
    {
        foreach ($eventIds as $eventId) {
            $event = $this->repository->findTaxEvent($eventId);

            if ($event === null || $event->status !== TaxEvent::STATUS_ASSESSED) {
                continue;
            }

            $this->repository->createTaxReservation([
                'tax_event_id'    => $event->id,
                'reserved_amount' => $event->tax_amount,
                'released_amount' => 0,
                'balance'         => $event->tax_amount,
            ]);

            $this->repository->updateTaxEventStatus($event->id, TaxEvent::STATUS_RESERVED);
        }
    }

    /**

     * Void a tax event.
     *
     * @param  string  $eventId
     * @return void
     */
    public function voidTaxEvent(string $eventId): void
    {
        $this->repository->voidTaxEvent($eventId);
    }
}

