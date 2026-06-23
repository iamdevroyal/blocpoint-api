<?php

namespace App\Modules\Auth\Listeners;

use App\Modules\Auth\Events\SuspiciousLoginDetected;
use App\Modules\Notification\Jobs\NotificationJob;
use App\Modules\Notification\Models\AppNotification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Log;

/**
 * Sends an email security alert when suspicious login activity is detected.
 * Queued — must not block the authentication flow.
 */
class SendLoginAlertListener implements ShouldQueue
{
    /**
     * Handle the SuspiciousLoginDetected event.
     *
     * @param  SuspiciousLoginDetected $event
     * @return void
     */
    public function handle(SuspiciousLoginDetected $event): void
    {
        try {
            $agent   = $event->agent;
            $subject = 'BlocPoint: Login Detected ⚠️';
            $body    = "Hi {$agent->first_name},\n\nWe detected a login attempt on your BlocPoint account that looks unusual.\n\nIf this was you, no action is required.\n\nIf this was NOT you, please change your PIN immediately and contact support@blocpoint.app.\n\nStay safe,\nThe BlocPoint Security Team";

            if ($agent->email) {
                NotificationJob::dispatch($agent, 'suspicious_login', AppNotification::CHANNEL_EMAIL, $agent->email, $body, $subject);
            }
            $recipient = $agent->phone ?? $agent->id;
            NotificationJob::dispatch($agent, 'suspicious_login', AppNotification::CHANNEL_IN_APP, $recipient, $body, $subject);
        } catch (\Throwable $e) {
            Log::error('SendLoginAlertListener failed', [
                'agent_id' => $event->agent->id ?? null,
                'error'    => $e->getMessage(),
            ]);
        }
    }
}
