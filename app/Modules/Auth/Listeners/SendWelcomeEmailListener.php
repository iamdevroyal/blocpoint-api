<?php

namespace App\Modules\Auth\Listeners;

use App\Modules\Auth\Events\AgentRegistered;
use App\Modules\Notification\Jobs\NotificationJob;
use App\Modules\Notification\Models\AppNotification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Log;

/**
 * Sends a welcome email to newly registered agents.
 * Queued so registration response is not blocked by email delivery.
 */
class SendWelcomeEmailListener implements ShouldQueue
{
    /**
     * Handle the AgentRegistered event.
     *
     * @param  AgentRegistered $event
     * @return void
     */
    public function handle(AgentRegistered $event): void
    {
        try {
            $agent   = $event->agent;
            $subject = 'Welcome to BlocPoint 🎉';
            $body    = "Hi {$agent->first_name},\n\nWelcome to BlocPoint! Your account has been created successfully.\n\nYou can now:\n• Send and receive money instantly\n• Pay with your BlocPoint SoftPOS terminal\n• Buy and sell stablecoins\n• Access micro-loans\n\nIf you need help, reach us at support@blocpoint.app.\n\nThe BlocPoint Team";

            if ($agent->email) {
                NotificationJob::dispatch($agent, 'welcome', AppNotification::CHANNEL_EMAIL, $agent->email, $body, $subject);
            }
            $recipient = $agent->phone ?? $agent->id;
            NotificationJob::dispatch($agent, 'welcome', AppNotification::CHANNEL_IN_APP, $recipient, $body, $subject);
        } catch (\Throwable $e) {
            Log::error('SendWelcomeEmailListener failed', [
                'agent_id' => $event->agent->id ?? null,
                'error'    => $e->getMessage(),
            ]);
        }
    }
}
