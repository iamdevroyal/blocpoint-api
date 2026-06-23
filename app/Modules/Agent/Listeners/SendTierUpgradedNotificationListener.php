<?php

namespace App\Modules\Agent\Listeners;

use App\Modules\Agent\Events\TierUpgraded;
use App\Modules\Notification\Jobs\NotificationJob;
use App\Modules\Notification\Models\AppNotification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;

/**
 * Notify the agent when their account tier is upgraded after KYC approval.
 * Uses NotificationJob for both email and in-app delivery.
 */
class SendTierUpgradedNotificationListener implements ShouldQueue
{
    use InteractsWithQueue;

    /**
     * Handle the TierUpgraded event.
     *
     * @param  TierUpgraded  $event
     * @return void
     */
    public function handle(TierUpgraded $event): void
    {
        $agent   = $event->agent;
        $oldTier = $event->oldTier;
        $newTier = $event->newTier;

        Log::info('TierUpgraded — sending notification', [
            'agent_id' => $agent->id,
            'old_tier' => $oldTier->name,
            'new_tier' => $newTier->name,
        ]);

        try {
            $subject = "BlocPoint: Account Upgraded to {$newTier->name} 🎉";
            $body    = "Congratulations {$agent->first_name}!\n\nYour account has been upgraded from {$oldTier->name} to {$newTier->name}.\n\nWith your new tier you now have access to higher transaction limits and more BlocPoint features.";

            if ($agent->email) {
                NotificationJob::dispatch($agent, 'tier_upgraded', AppNotification::CHANNEL_EMAIL, $agent->email, $body, $subject);
            }
            $recipient = $agent->phone ?? $agent->id;
            NotificationJob::dispatch($agent, 'tier_upgraded', AppNotification::CHANNEL_IN_APP, $recipient, $body, $subject);
        } catch (\Throwable $e) {
            Log::error('SendTierUpgradedNotificationListener: notification failed', [
                'agent_id' => $agent->id,
                'error'    => $e->getMessage(),
            ]);
        }
    }
}
