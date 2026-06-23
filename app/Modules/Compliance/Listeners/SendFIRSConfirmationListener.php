<?php

namespace App\Modules\Compliance\Listeners;

use App\Modules\Compliance\Events\TaxSubmittedToFIRS;
use App\Modules\Compliance\Notifications\FIRSSubmissionConfirmationNotification;
use App\Modules\Agent\Models\Agent;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;

/**
 * SendFIRSConfirmationListener — Notifies the agent after a successful FIRS submission.
 *
 * Triggered by: TaxSubmittedToFIRS event
 * Delivers:     FIRSSubmissionConfirmationNotification via mail
 * Queue:        yes (implements ShouldQueue)
 */
class SendFIRSConfirmationListener implements ShouldQueue
{
    use InteractsWithQueue;

    /**
     * Handle the TaxSubmittedToFIRS event.
     *
     * Loads the agent and sends the email confirmation notification.
     * Failures are logged but do not bubble up — a failed notification
     * should never cause a submitted remittance to be retried.
     *
     * @param  TaxSubmittedToFIRS  $event
     * @return void
     */
    public function handle(TaxSubmittedToFIRS $event): void
    {
        try {
            $agent = Agent::find($event->submission->agent_id);

            if ($agent === null) {
                Log::warning('SendFIRSConfirmationListener: agent not found', [
                    'agent_id'      => $event->submission->agent_id,
                    'submission_id' => $event->submission->id,
                ]);
                return;
            }

            $agent->notify(new FIRSSubmissionConfirmationNotification($event->submission));

        } catch (\Throwable $e) {
            Log::error('SendFIRSConfirmationListener failed', [
                'submission_id' => $event->submission->id,
                'error'         => $e->getMessage(),
            ]);
        }
    }
}
