<?php

namespace App\Modules\Payment\Services;

use App\Modules\Agent\Models\Agent;
use App\Modules\Payment\Events\PaymentCompleted;
use App\Modules\Payment\Events\PaymentFailed;
use App\Modules\Payment\Events\PaymentIntentCreated;
use App\Modules\Payment\Models\Payment;
use App\Modules\Payment\Repositories\PaymentRepositoryInterface;
use App\Modules\Transaction\Models\Transaction;
use App\Modules\Transaction\Services\TransactionService;
use App\Modules\Wallet\Services\WalletService;
use App\Modules\Transaction\Repositories\TransactionRepositoryInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Orchestrates SoftPOS card payment lifecycle:
 * createIntent → confirm (from SoftPOS webhook) → credit wallet.
 */
class PaymentService
{
    public function __construct(
        protected PaymentRepositoryInterface      $paymentRepository,
        protected TransactionRepositoryInterface  $transactionRepository,
        protected TransactionService              $transactionService,
        protected WalletService                   $walletService,
        protected SoftPosClient                   $softPosClient
    ) {}

    /**
     * Create a payment intent.
     * Talks to the Kotlin SoftPOS service to get an intent ID,
     * then creates a pending transaction + payment record.
     *
     * @param  Agent  $agent
     * @param  float  $amount
     * @param  string $currency
     * @return Payment
     */
    public function createIntent(Agent $agent, float $amount, string $currency = 'NGN'): Payment
    {
        $wallet    = $this->walletService->getOrCreateWallet($agent->id, $currency);
        $reference = 'PAY-' . Str::uuid()->toString();

        // Create intent on SoftPOS service
        $intentId = $this->softPosClient->createIntent([
            'amount'    => $amount,
            'currency'  => $currency,
            'reference' => $reference,
            'agent_id'  => $agent->id,
        ]);

        // Create a pending transaction via repository (ensures events and consistency)
        $transaction = $this->transactionRepository->create([
            'agent_id'     => $agent->id,
            'wallet_id'    => $wallet->id,
            'reference'    => $reference,
            'type'         => Transaction::TYPE_PAYMENT,
            'direction'    => Transaction::DIRECTION_CREDIT,
            'amount'       => $amount,
            'fee'          => 0,
            'total_amount' => $amount,
            'status'       => Transaction::STATUS_PENDING,
            'metadata'     => ['source' => 'softpos', 'currency' => $currency],
        ]);

        // Create payment detail record
        $payment = $this->paymentRepository->create([
            'transaction_id' => $transaction->id,
            'intent_id'      => $intentId,
            'status'         => Payment::STATUS_PENDING,
        ]);

        event(new PaymentIntentCreated($payment));

        return $payment;
    }

    /**
     * Confirm a payment after SoftPOS processes the card.
     *
     * @param  Payment $payment
     * @param  array   $softPosResult  ['card_scheme', 'last_four', 'auth_code', 'rrn', 'stan', 'acquirer_response']
     * @return Payment
     */
    public function confirm(Payment $payment, array $softPosResult): Payment
    {
        $transaction = $payment->transaction;

        // Idempotency guard: if already confirmed and transaction completed, do nothing
        if ($payment->status === Payment::STATUS_CONFIRMED && $transaction->status === Transaction::STATUS_COMPLETED) {
            return $payment->fresh();
        }

        // Cannot confirm cancelled or failed payments
        if (in_array($payment->status, [Payment::STATUS_CANCELLED, Payment::STATUS_FAILED], true)) {
            throw new InvalidArgumentException('Cannot confirm a cancelled or failed payment.');
        }

        // Only pending transactions can transition to completed
        if ($transaction->status !== Transaction::STATUS_PENDING) {
            throw new InvalidArgumentException('Payment transaction is not in a confirmable state.');
        }

        DB::connection('core')->transaction(function () use (&$payment, $transaction, $softPosResult) {
            // Credit the agent's wallet
            $this->walletService->credit(
                $transaction->wallet_id,
                (float) $transaction->amount,
                "payment:{$transaction->reference}"
            );

            // Update payment with card details
            $payment->update([
                'card_scheme'        => $softPosResult['card_scheme'] ?? null,
                'last_four'          => $softPosResult['last_four'] ?? null,
                'auth_code'          => $softPosResult['auth_code'] ?? null,
                'rrn'                => $softPosResult['rrn'] ?? null,
                'stan'               => $softPosResult['stan'] ?? null,
                'acquirer_response'  => $softPosResult['acquirer_response'] ?? $softPosResult,
                'status'             => Payment::STATUS_CONFIRMED,
            ]);

            // Complete the transaction
            $transaction->update([
                'status'             => Transaction::STATUS_COMPLETED,
                'external_reference' => $payment->intent_id,
            ]);
        });

        event(new PaymentCompleted($payment));

        return $payment->fresh();
    }

    /**
     * Cancel a pending payment intent.
     *
     * @param  Payment $payment
     * @return Payment
     */
    public function cancel(Payment $payment): Payment
    {
        // Idempotency: repeated cancel should be safe and non-mutating
        if ($payment->status === Payment::STATUS_CANCELLED) {
            return $payment->fresh();
        }

        // Guard against cancelling already confirmed payments
        if ($payment->status === Payment::STATUS_CONFIRMED) {
            throw new InvalidArgumentException('Cannot cancel a confirmed payment.');
        }

        $this->softPosClient->cancelIntent($payment->intent_id);

        DB::connection('core')->transaction(function () use ($payment) {
            $payment->update(['status' => Payment::STATUS_CANCELLED]);
            $payment->transaction->update(['status' => Transaction::STATUS_FAILED]);
        });

        event(new PaymentFailed($payment, 'Cancelled by agent'));

        return $payment->fresh();
    }

    /**
     * Get the current status of a payment by intent ID.
     *
     * @param  string $intentId
     * @return Payment|null
     */
    public function getStatus(string $intentId): ?Payment
    {
        return $this->paymentRepository->findByIntentId($intentId);
    }
}
