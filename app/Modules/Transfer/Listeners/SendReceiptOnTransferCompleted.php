<?php

namespace App\Modules\Transfer\Listeners;

use App\Modules\Notification\Jobs\NotificationJob;
use App\Modules\Notification\Models\AppNotification;
use App\Modules\Transfer\Events\TransferCompleted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Log;

/**
 * Sends email receipt + creates in-app record when a NIP transfer completes.
 *
 * Queued via ShouldQueue so the HTTP response returns immediately.
 * NotificationJob handles the actual delivery asynchronously.
 */
class SendReceiptOnTransferCompleted implements ShouldQueue
{
    /**
     * Handle the TransferCompleted event.
     *
     * @param  TransferCompleted $event
     * @return void
     */
    public function handle(TransferCompleted $event): void
    {
        try {
            $txn   = $event->transaction;
            $agent = $txn->agent;

            if (!$agent) return;

            $amount    = number_format((float) $txn->total_amount, 2);
            $reference = $txn->reference ?? 'N/A';
            $subject   = 'BlocPoint: Transfer Successful';
            $body      = "Your NIP transfer of ₦{$amount} has been completed successfully.\n\nReference: {$reference}\n\nIf you did not initiate this transfer, please contact support@blocpoint.app immediately.";

            // Email receipt — only if agent has an email address
            if ($agent->email) {
                NotificationJob::dispatch($agent, 'transfer_receipt', AppNotification::CHANNEL_EMAIL, $agent->email, $body, $subject);
            }

            // In-app record — phone-based agents may not have email; use phone ?? id
            $recipient = $agent->phone ?? $agent->id;
            NotificationJob::dispatch($agent, 'transfer_receipt', AppNotification::CHANNEL_IN_APP, $recipient, $body, $subject);
        } catch (\Throwable $e) {
            Log::error('SendReceiptOnTransferCompleted failed', [
                'transaction_id' => $event->transaction->id ?? null,
                'error'          => $e->getMessage(),
            ]);
        }
    }
}
