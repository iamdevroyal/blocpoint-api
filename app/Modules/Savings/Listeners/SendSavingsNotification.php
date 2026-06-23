<?php

namespace App\Modules\Savings\Listeners;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Log;

/**
 * Send Savings Notification
 *
 * Listens to all savings domain events and records in-app notifications
 * via the Notification module's NotificationService.
 *
 * Registered events:
 *  - SavingsFunded, SavingsWithdrawn
 *  - LockCreated, LockMatured
 *  - GoalCompleted
 *  - RoundUpCaptured
 */
class SendSavingsNotification implements ShouldQueue
{
    /**
     * @param \App\Modules\Notification\Services\NotificationService $notificationService
     * @param \App\Modules\Agent\Models\Agent $agentModel (as a proxy for finding agents)
     */
    public function __construct(
        protected \App\Modules\Notification\Services\NotificationService $notificationService
    ) {}

    /**
     * Handle any savings domain event.
     *
     * @param  object $event  Any of the registered savings events
     * @return void
     */
    public function handle(object $event): void
    {
        Log::info('SendSavingsNotification: processing event', [
            'event' => class_basename($event),
        ]);
        $eventName = class_basename($event);

        // Extract agent/vault info generically
        $agentId = match (true) {
            isset($event->transaction) => $event->transaction->agent_id,
            isset($event->vault)       => $event->vault->agent_id,
            isset($event->plan)        => $event->plan->agent_id,
            default                    => null,
        };

        if (!$agentId) {
            Log::warning("SendSavingsNotification: Could not resolve agent for event [{$eventName}]");
            return;
        }

        /** @var \App\Modules\Agent\Models\Agent $agent */
        $agent = \App\Modules\Agent\Models\Agent::find($agentId);
        if (!$agent) {
             Log::warning("SendSavingsNotification: Agent [{$agentId}] not found for event [{$eventName}]");
             return;
        }

        $body = $this->resolveNotificationBody($event);
        $subject = "BlocPoint: " . $this->resolveNotificationSubject($eventName);

        Log::info("SendSavingsNotification: Sending [{$eventName}] to agent [{$agentId}]");

        // Record in-app notification — use phone as recipient (agents are phone-based)
        // Fallback to agent ID string if phone is null to prevent TypeError
        $recipient = $agent->phone ?? $agent->id;

        $this->notificationService->send(
            $agent,
            'savings_alert',
            'in_app',
            $recipient,
            $body,
            $subject
        );

        // Bust the 3-minute cache so the bell icon shows the new notification immediately
        $this->notificationService->bustNotificationCache($agentId);

        Log::info("SendSavingsNotification: delivered [{$eventName}] to agent [{$agentId}]");
    }

    /**
     * Resolve notification body based on event type.
     * Each event carries different properties — LockCreated has 'plan', not 'transaction'.
     */
    protected function resolveNotificationBody(object $event): string
    {
        $name = class_basename($event);

        return match ($name) {
            'SavingsFunded'    => sprintf(
                'You have successfully funded your savings vault with ₦%s.',
                number_format($event->transaction->amount ?? 0, 2)
            ),
            'SavingsWithdrawn' => sprintf(
                'You have successfully withdrawn ₦%s from your savings vault.',
                number_format($event->transaction->amount ?? 0, 2)
            ),
            'LockCreated'      => sprintf(
                'BlocLock created: ₦%s locked for %d days at %.1f%% p.a.',
                number_format($event->plan->amount ?? 0, 2),
                $event->plan->tenure_days ?? 0,
                ($event->plan->interest_rate ?? 0) * 100
            ),
            'LockMatured'      => sprintf(
                'Your BlocLock plan (%s) has matured! Payout credited to your wallet.',
                $event->plan->plan_ref ?? 'N/A'
            ),
            'GoalCompleted'    => sprintf(
                'Congratulations! You reached your savings goal: %s.',
                $event->plan->goal_name ?? 'Savings Goal'
            ),
            'RoundUpCaptured'  => sprintf(
                'Spare change alert! ₦%s rounded up and saved.',
                number_format($event->transaction->amount ?? 0, 2)
            ),
            default            => "Savings activity: {$name}",
        };
    }

    /**
     * Resolve notification subject based on event name.
     */
    protected function resolveNotificationSubject(string $eventName): string
    {
        return match ($eventName) {
            'SavingsFunded'    => 'Savings Funded',
            'SavingsWithdrawn' => 'Withdrawal Successful',
            'LockCreated'      => 'New Lock Plan',
            'LockMatured'      => 'Lock Matured',
            'GoalCompleted'    => 'Goal Achieved! 🏆',
            'RoundUpCaptured' => 'Spare Change Saved',
            default            => 'Savings Activity'
        };
    }
}
