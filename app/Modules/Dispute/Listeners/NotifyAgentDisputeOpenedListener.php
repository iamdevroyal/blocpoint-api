<?php

namespace App\Modules\Dispute\Listeners;

use App\Modules\Dispute\Events\DisputeOpened;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;

/**
 * NotifyAgentDisputeOpenedListener — confirm dispute receipt to the agent by email.
 *
 * Queued so it doesn't block the HTTP response.
 * When the Notification module (SMS) is built, add SMS channel here.
 */
class NotifyAgentDisputeOpenedListener implements ShouldQueue
{
    use InteractsWithQueue;

    /**
     * Handle the DisputeOpened event.
     *
     * @param  DisputeOpened  $event
     * @return void
     */
    public function handle(DisputeOpened $event): void
    {
        $agent   = $event->agent;
        $dispute = $event->dispute;

        Log::info('NotifyAgentDisputeOpenedListener: sending acknowledgement', [
            'dispute_id' => $dispute->id,
            'agent_id'   => $agent->id,
        ]);

        if (!$agent->email) {
            return;
        }

        try {
            $agent->notify(new class($dispute) extends Notification {
                use Queueable;

                public function __construct(
                    private readonly \App\Modules\Dispute\Models\Dispute $dispute
                ) {}

                /**
                 * @param  mixed  $notifiable
                 * @return array<string>
                 */
                public function via(mixed $notifiable): array
                {
                    return ['mail'];
                }

                /**
                 * @param  mixed  $notifiable
                 * @return MailMessage
                 */
                public function toMail(mixed $notifiable): MailMessage
                {
                    return (new MailMessage)
                        ->subject('📋 Your Dispute Has Been Received — BlocPoint')
                        ->greeting("Hello {$notifiable->name}!")
                        ->line('We have received your dispute and it is now under review.')
                        ->line("**Dispute Reference:** {$this->dispute->id}")
                        ->line("**Type:** {$this->dispute->dispute_type}")
                        ->line('Our team will review your case and respond within 2-5 business days.')
                        ->action('View Dispute Status', url("/disputes/{$this->dispute->id}"));
                }
            });
        } catch (\Throwable $e) {
            Log::error('NotifyAgentDisputeOpenedListener: mail failed', [
                'dispute_id' => $dispute->id,
                'agent_id'   => $agent->id,
                'error'      => $e->getMessage(),
            ]);
        }
    }
}
