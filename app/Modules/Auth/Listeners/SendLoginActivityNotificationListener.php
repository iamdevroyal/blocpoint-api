<?php

namespace App\Modules\Auth\Listeners;

use App\Modules\Auth\Events\AgentLoggedIn;
use App\Modules\Notification\Jobs\NotificationJob;
use App\Modules\Notification\Models\AppNotification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Log;

/**
 * Creates an in-app "login activity" notification every time an agent logs in.
 *
 * - Uses CHANNEL_IN_APP only — no email for routine logins.
 * - Provides a live audit trail visible in the notification bell.
 * - Queued so it never blocks the login API response.
 */
class SendLoginActivityNotificationListener implements ShouldQueue
{
    /**
     * Handle the AgentLoggedIn event.
     *
     * @param  AgentLoggedIn $event
     * @return void
     */
    public function handle(AgentLoggedIn $event): void
    {
        try {
            $agent   = $event->agent;
            $subject = 'Login Activity';
            $body    = "New login to your BlocPoint account at " . now()->format('d M Y, g:ia') . ".";

            // In-app only — routine logins don't warrant an email.
            // Suspicious logins (new device) get a separate email via SendLoginAlertListener.
            NotificationJob::dispatch(
                $agent,
                'login_activity',
                AppNotification::CHANNEL_IN_APP,
                $agent->id,
                $body,
                $subject
            );
        } catch (\Throwable $e) {
            Log::error('SendLoginActivityNotificationListener failed', [
                'agent_id' => $event->agent->id ?? null,
                'error'    => $e->getMessage(),
            ]);
        }
    }
}
