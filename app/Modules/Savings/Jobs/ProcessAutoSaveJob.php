<?php

namespace App\Modules\Savings\Jobs;

use App\Modules\Savings\Repositories\SavingsRepositoryInterface;
use App\Modules\Savings\Services\BlocGoalService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;

/**
 * Process Auto Save Job
 *
 * Scheduled daily at 09:00.
 * Processes all BlocGoal plans with auto_save_enabled = true
 * whose auto_save_rule schedule is due today (e.g. daily, weekly on a given day).
 */
class ProcessAutoSaveJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /** @var int Maximum attempts before failing */
    public int $tries = 3;

    /**
     * Execute the job.
     *
     * @param  SavingsRepositoryInterface $repository
     * @param  BlocGoalService            $service
     * @return void
     */
    public function handle(SavingsRepositoryInterface $repository, BlocGoalService $service): void
    {
        $plans = $repository->getDueAutoSavePlans();

        foreach ($plans as $plan) {
            try {
                $rule   = $plan->auto_save_rule;
                $amount = $rule['amount'] ?? 0;

                if ($amount <= 0 || !$this->isDueToday($rule)) {
                    continue;
                }

                $ref      = 'ASV-' . $plan->id . '-' . now()->toDateString();
                $walletId = 'auto_save_system'; // Wallet debit handled by wallet service integration

                $service->fund($plan->goal_ref, $plan->agent_id, $amount, $ref, $walletId);

                Log::info("ProcessAutoSaveJob: Auto-saved ₦{$amount} for goal {$plan->goal_ref}.");
            } catch (\Throwable $e) {
                Log::error("ProcessAutoSaveJob: Failed for plan {$plan->id}: {$e->getMessage()}");
            }
        }
    }

    /**
     * Determine if a given auto_save_rule is due today.
     *
     * Supports frequency: 'daily', 'weekly' (checks day_of_week), 'monthly' (checks day of month).
     *
     * @param  array|null $rule
     * @return bool
     */
    private function isDueToday(?array $rule): bool
    {
        if (empty($rule['frequency'])) {
            return false;
        }

        return match ($rule['frequency']) {
            'daily'   => true,
            'weekly'  => Carbon::now()->dayOfWeek === (int) ($rule['day_of_week'] ?? 1),
            'monthly' => Carbon::now()->day === (int) ($rule['day_of_month'] ?? 1),
            default   => false,
        };
    }
}
