<?php

namespace App\Modules\Stablecoin\Listeners;

use App\Modules\Notification\Jobs\NotificationJob;
use App\Modules\Notification\Models\AppNotification;
use App\Modules\Stablecoin\Events\StablecoinOrderCompleted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Log;

/**
 * Sends email receipt + in-app notification when a stablecoin buy/sell order completes.
 *
 * Already implements ShouldQueue — updated to dispatch NotificationJob instead of
 * calling NotificationService directly, so the actual email send is also async.
 */
class SendStablecoinReceiptListener implements ShouldQueue
{
    /**
     * Handle the event.
     *
     * @param  StablecoinOrderCompleted  $event
     * @return void
     */
    public function handle(StablecoinOrderCompleted $event): void
    {
        try {
            $order = $event->order;
            $agent = $order->agent;

            if (!$agent) return;

            $txnLabel = $order->order_type === 'buy' ? 'Stablecoin Purchase' : 'Stablecoin Sale';
            $amount   = number_format((float) $order->fiat_amount, 2);
            $subject  = "BlocPoint: {$txnLabel} Complete";
            $body     = "Your {$txnLabel} of ₦{$amount} has been completed successfully.\n\nIf you did not initiate this, please contact support@blocpoint.app immediately.";

            if ($agent->email) {
                NotificationJob::dispatch($agent, 'stablecoin_order', AppNotification::CHANNEL_EMAIL, $agent->email, $body, $subject);
            }
            $recipient = $agent->phone ?? $agent->id;
            NotificationJob::dispatch($agent, 'stablecoin_order', AppNotification::CHANNEL_IN_APP, $recipient, $body, $subject);
        } catch (\Throwable $e) {
            Log::error('SendStablecoinReceiptListener failed', [
                'order_id' => $event->order->id ?? null,
                'error'    => $e->getMessage(),
            ]);
        }
    }
}
