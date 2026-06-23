<?php

namespace App\Modules\Wallet\Listeners;

use App\Modules\Notification\Jobs\NotificationJob;
use App\Modules\Notification\Models\AppNotification;
use App\Modules\Wallet\Events\WalletCredited;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Log;

/**
 * Sends email + in-app alert when a wallet receives funds.
 * Queued — must not block the credit operation.
 */
class SendWalletCreditAlertListener implements ShouldQueue
{
    /**
     * Handle the WalletCredited event.
     *
     * @param  WalletCredited $event
     * @return void
     */
    public function handle(WalletCredited $event): void
    {
        try {
            $wallet = $event->wallet;
            $agent  = $wallet->agent;

            if (!$agent) return;

            $amount  = number_format($event->amount, 2);
            $curr    = strtoupper($wallet->currency);
            $subject = "BlocPoint: {$curr} Wallet Funded";
            $body    = "Your {$curr} wallet has been credited with {$curr} {$amount}.\n\nNew balance: {$curr} " . number_format((float) $wallet->available_balance, 2) . "\n\nIf you did not expect this deposit, please contact support@blocpoint.app.";

            // Only send email alert if the agent has an email address registered
            if ($agent->email) {
                NotificationJob::dispatch($agent, 'wallet_credit', AppNotification::CHANNEL_EMAIL, $agent->email, $body, $subject);
            }

            // In-app uses phone as recipient identifier (agents are phone-based; email optional)
            $recipient = $agent->phone ?? $agent->id;
            NotificationJob::dispatch($agent, 'wallet_credit', AppNotification::CHANNEL_IN_APP, $recipient, $body, $subject);
        } catch (\Throwable $e) {
            Log::error('SendWalletCreditAlertListener failed', [
                'wallet_id' => $event->wallet->id ?? null,
                'error'     => $e->getMessage(),
            ]);
        }
    }
}
