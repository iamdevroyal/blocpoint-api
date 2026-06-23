<?php

namespace App\Modules\Dispute\Listeners;

use App\Modules\Dispute\Events\DisputeResolved;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;

/**
 * NotifyAgentDisputeResolvedListener — email the agent with the resolution outcome.
 *
 * Queued so it does not block the admin HTTP response.
 * When the Notification module (SMS) is built, add SMS channel here.
 */
class NotifyAgentDisputeResolvedListener implements ShouldQueue
{
    use InteractsWithQueue;

    /**
     * Handle the DisputeResolved event.
     *
     * @param  DisputeResolved  $event
     * @return void
     */
    public function handle(DisputeResolved $event): void
    {
        $dispute    = $event->dispute;
        $resolution = $event->resolution;

        // Load agent from the dispute record
        $agent = $dispute->agent;

        Log::info('NotifyAgentDisputeResolvedListener: sending outcome notification', [
            'dispute_id' => $dispute->id,
            'resolution' => $resolution,
            'agent_id'   => $agent->id,
        ]);

        if (!$agent->email) {
            return;
        }

        try {
            $agent->notify(new class($dispute, $resolution) extends Notification {
                use Queueable;

                public function __construct(
                    private readonly \App\Modules\Dispute\Models\Dispute $dispute,
                    private readonly string $resolution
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
                    $outcomeLabel = match ($this->resolution) {
                        'refunded'  => '✅ Your dispute has been resolved and a refund has been processed to your wallet.',
                        'rejected'  => '❌ After review, your dispute could not be upheld.',
                        'no_action' => 'ℹ️ Your dispute has been reviewed. No further action was required.',
                        default     => 'Your dispute has been resolved.',
                    };

                    return (new MailMessage)
                        ->subject('📋 Your Dispute Has Been Resolved — BlocPoint')
                        ->greeting("Hello {$notifiable->name}!")
                        ->line($outcomeLabel)
                        ->line("**Dispute Reference:** {$this->dispute->id}")
                        ->line("**Resolution Notes:** {$this->dispute->resolution_notes}")
                        ->action('View Dispute Details', url("/disputes/{$this->dispute->id}"))
                        ->line('If you have further questions, please contact our support team.');
                }
            });
        } catch (\Throwable $e) {
            Log::error('NotifyAgentDisputeResolvedListener: mail failed', [
                'dispute_id' => $dispute->id,
                'error'      => $e->getMessage(),
            ]);
        }
    }
}
