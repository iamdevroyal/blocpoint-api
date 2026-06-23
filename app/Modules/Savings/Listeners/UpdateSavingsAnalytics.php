<?php

namespace App\Modules\Savings\Listeners;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Log;

/**
 * Update Savings Analytics
 *
 * Listens to all savings domain events and posts metrics to the Reporting module.
 * Currently logs; will delegate to ReportingService when that module is wired.
 *
 * Registered events:
 *  - SavingsFunded, SavingsWithdrawn
 *  - LockCreated, LockMatured
 *  - GoalCompleted
 *  - RoundUpCaptured
 */
class UpdateSavingsAnalytics implements ShouldQueue
{
    /**
     * Handle any savings domain event.
     *
     * @param  object $event
     * @return void
     */
    public function handle(object $event): void
    {
        $eventName = class_basename($event);

        $amount = match (true) {
            isset($event->transaction) => $event->transaction->amount,
            isset($event->plan)        => $event->plan->amount ?? 0,
            default                    => 0,
        };

        Log::info("UpdateSavingsAnalytics: [{$eventName}] amount=[{$amount}]");

        // TODO: Delegate to App\Modules\Reporting\Services\AnalyticsService
        // $this->analyticsService->trackSavingsEvent($eventName, $amount, $event);
    }
}
