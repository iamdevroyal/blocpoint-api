<?php

namespace App\Modules\GiftCard\Listeners;

use App\Modules\GiftCard\Events\GiftCardOrdered;
use App\Modules\Notification\Jobs\NotificationJob;
use App\Modules\Notification\Models\AppNotification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Log;

/**
 * Sends email receipt + in-app record when a gift card order is completed.
 *
 * Already implements ShouldQueue — updated to dispatch NotificationJob
 * so actual email delivery is also completely async.
 */
class SendGiftCardReceiptListener implements ShouldQueue
{
    /**
     * Handle the event.
     *
     * @param  GiftCardOrdered  $event
     * @return void
     */
    public function handle(GiftCardOrdered $event): void
    {
        try {
            $order = $event->order;
            $agent = $order->agent;

            if (!$agent) return;

            $amount  = number_format((float) $order->amount, 2);
            $subject = 'BlocPoint: Gift Card Order Successful';
            $body    = "Your gift card order worth ₦{$amount} has been processed successfully.\n\nIf you did not initiate this, please contact support@blocpoint.app immediately.";

            if ($agent->email) {
                NotificationJob::dispatch($agent, 'gift_card', AppNotification::CHANNEL_EMAIL, $agent->email, $body, $subject);
            }
            $recipient = $agent->phone ?? $agent->id;
            NotificationJob::dispatch($agent, 'gift_card', AppNotification::CHANNEL_IN_APP, $recipient, $body, $subject);
        } catch (\Throwable $e) {
            Log::error('SendGiftCardReceiptListener failed', [
                'order_id' => $event->order->id ?? null,
                'error'    => $e->getMessage(),
            ]);
        }
    }
}
