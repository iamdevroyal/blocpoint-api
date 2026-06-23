<?php

namespace App\Modules\Lending\Listeners;

use App\Modules\Lending\Events\LoanApproved;
use App\Modules\Lending\Events\LoanDefaulted;
use App\Modules\Notification\Jobs\NotificationJob;
use App\Modules\Notification\Models\AppNotification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Log;

/**
 * Sends email + in-app notifications for key loan lifecycle events.
 *
 * - LoanApproved  → "Your loan of ₦X has been approved"
 * - LoanDefaulted → "Your loan of ₦X is now in default"
 *
 * Updated to use NotificationJob::dispatch() so email delivery is fully async.
 */
class SendLoanStatusNotificationListener implements ShouldQueue
{
    /**
     * Handle a loan-approved event.
     *
     * @param  LoanApproved $event
     * @return void
     */
    public function onApproved(LoanApproved $event): void
    {
        try {
            $loan  = $event->loan;
            $agent = $loan->agent;

            if (!$agent) return;

            $amount  = number_format((float) $loan->amount, 2);
            $subject = 'BlocPoint: Loan Approved';
            $body    = "Your loan application of ₦{$amount} has been approved and will be disbursed to your wallet shortly.\n\nPlease ensure timely repayment to maintain your credit score.";

            if ($agent->email) {
                NotificationJob::dispatch($agent, 'loan_approved', AppNotification::CHANNEL_EMAIL, $agent->email, $body, $subject);
            }
            $recipient = $agent->phone ?? $agent->id;
            NotificationJob::dispatch($agent, 'loan_approved', AppNotification::CHANNEL_IN_APP, $recipient, $body, $subject);
        } catch (\Throwable $e) {
            Log::error('SendLoanStatusNotificationListener (approved) failed', [
                'loan_id' => $event->loan->id ?? null,
                'error'   => $e->getMessage(),
            ]);
        }
    }

    /**
     * Handle a loan-defaulted event.
     *
     * @param  LoanDefaulted $event
     * @return void
     */
    public function onDefaulted(LoanDefaulted $event): void
    {
        try {
            $loan  = $event->loan;
            $agent = $loan->agent;

            if (!$agent) return;

            $amount  = number_format((float) $loan->total_repayable, 2);
            $subject = 'BlocPoint: Loan Default Notice';
            $body    = "Your loan of ₦{$amount} is now in default status.\n\nPlease contact support@blocpoint.app immediately to avoid account suspension and credit score impact.";

            if ($agent->email) {
                NotificationJob::dispatch($agent, 'loan_defaulted', AppNotification::CHANNEL_EMAIL, $agent->email, $body, $subject);
            }
            $recipient = $agent->phone ?? $agent->id;
            NotificationJob::dispatch($agent, 'loan_defaulted', AppNotification::CHANNEL_IN_APP, $recipient, $body, $subject);
        } catch (\Throwable $e) {
            Log::error('SendLoanStatusNotificationListener (defaulted) failed', [
                'loan_id' => $event->loan->id ?? null,
                'error'   => $e->getMessage(),
            ]);
        }
    }
}
