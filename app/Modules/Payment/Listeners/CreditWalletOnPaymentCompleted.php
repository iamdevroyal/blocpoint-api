<?php

namespace App\Modules\Payment\Listeners;

use App\Modules\Notification\Jobs\NotificationJob;
use App\Modules\Notification\Models\AppNotification;
use App\Modules\Payment\Events\PaymentCompleted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Log;

/**
 * Sends email receipt + in-app record when a SoftPOS card payment completes.
 *
 * Queued via ShouldQueue so the payment webhook response returns immediately.
 * NotificationJob handles delivery asynchronously via worker.
 */
class CreditWalletOnPaymentCompleted implements ShouldQueue
{
    /**
     * Handle the PaymentCompleted event.
     *
     * @param  PaymentCompleted $event
     * @return void
     */
    public function handle(PaymentCompleted $event): void
    {
        try {
            $transaction = $event->payment->transaction;
            $agent       = $transaction?->agent;

            if (!$agent) return;

            $amount  = number_format((float) $transaction->amount, 2);
            $subject = 'BlocPoint: Card Payment Received';
            $body    = "Your SoftPOS card payment of ₦{$amount} has been processed successfully.\n\nIf you did not initiate this transaction, please contact support@blocpoint.app immediately.";

            if ($agent->email) {
                NotificationJob::dispatch($agent, 'card_payment', AppNotification::CHANNEL_EMAIL, $agent->email, $body, $subject);
            }
            $recipient = $agent->phone ?? $agent->id;
            NotificationJob::dispatch($agent, 'card_payment', AppNotification::CHANNEL_IN_APP, $recipient, $body, $subject);
        } catch (\Throwable $e) {
            Log::error('CreditWalletOnPaymentCompleted notification failed', [
                'payment_id' => $event->payment->id ?? null,
                'error'      => $e->getMessage(),
            ]);
        }
    }
}
