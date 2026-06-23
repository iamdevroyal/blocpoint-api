<?php

namespace App\Modules\Savings\Providers;

use App\Modules\Agent\Events\AgentCreated;
use App\Modules\Savings\Events\GoalCompleted;
use App\Modules\Savings\Events\LockCreated;
use App\Modules\Savings\Events\LockMatured;
use App\Modules\Savings\Events\RoundUpCaptured;
use App\Modules\Savings\Events\SavingsFunded;
use App\Modules\Savings\Events\SavingsWithdrawn;
use App\Modules\Savings\Jobs\AccrueDailyInterestJob;
use App\Modules\Savings\Jobs\ProcessAutoSaveJob;
use App\Modules\Savings\Jobs\ProcessMaturityJob;
use App\Modules\Savings\Jobs\ReconcileSavingsLedgerJob;
use App\Modules\Savings\Listeners\CreateBlocFlexVaultOnAgentCreated;
use App\Modules\Savings\Listeners\RecordSavingsTransactionListener;
use App\Modules\Savings\Listeners\SendSavingsNotification;
use App\Modules\Savings\Listeners\TriggerBlocRoundOnInflow;
use App\Modules\Savings\Listeners\TriggerBlocRoundOnTransfer;
use App\Modules\Savings\Listeners\UpdateSavingsAnalytics;
use App\Modules\Savings\Repositories\EloquentSavingsRepository;
use App\Modules\Savings\Repositories\SavingsRepositoryInterface;
use App\Modules\Savings\Services\BlocFlexService;
use App\Modules\Savings\Services\BlocGoalService;
use App\Modules\Savings\Services\BlocLockService;
use App\Modules\Savings\Services\BlocRoundService;
use App\Modules\Savings\Services\InterestEngine;
use App\Modules\Savings\Services\SavingsOrchestrator;
use App\Modules\Savings\Services\SavingsReconciliationService;
use App\Modules\Savings\Services\YieldAllocationService;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

/**
 * Savings Service Provider
 *
 * Auto-discovered by ModuleServiceProvider (scans app/Modules/{Module}/Providers/).
 * Binds repositories, registers event listeners, and schedules jobs.
 */
class SavingsServiceProvider extends ServiceProvider
{
    /**
     * Register bindings into the container.
     *
     * @return void
     */
    public function register(): void
    {
        // Repository binding
        $this->app->bind(SavingsRepositoryInterface::class, EloquentSavingsRepository::class);

        // Services as singletons
        $this->app->singleton(SavingsOrchestrator::class);
        $this->app->singleton(InterestEngine::class);
        $this->app->singleton(BlocFlexService::class);
        $this->app->singleton(BlocLockService::class);
        $this->app->singleton(BlocGoalService::class);
        $this->app->singleton(BlocRoundService::class);
        $this->app->singleton(YieldAllocationService::class);
        $this->app->singleton(SavingsReconciliationService::class);
    }

    /**
     * Bootstrap event listeners and scheduled jobs.
     *
     * @return void
     */
    public function boot(): void
    {
        // ─── Agent lifecycle ──────────────────────────────────────────────────
        // Auto-provision BlocFlex vault for every new agent
        Event::listen(AgentCreated::class, CreateBlocFlexVaultOnAgentCreated::class);

        // ─── BlocRound Triggers ───────────────────────────────────────────────
        // Transfer-out trigger (default ON — always registered)
        if (class_exists(\App\Modules\Transfer\Events\TransferCompleted::class)) {
            Event::listen(\App\Modules\Transfer\Events\TransferCompleted::class, TriggerBlocRoundOnTransfer::class);
        }

        // Inflow trigger (WalletCredited — always registered)
        if (class_exists(\App\Modules\Wallet\Events\WalletCredited::class)) {
            Event::listen(\App\Modules\Wallet\Events\WalletCredited::class, TriggerBlocRoundOnInflow::class);
        }

        // Bill payment trigger — commented out until Payment module defines BillPaymentCompleted
        // Event::listen(\App\Modules\Payment\Events\BillPaymentCompleted::class, TriggerBlocRoundOnBillPayment::class);

        // ─── Savings Domain Events → Notifications & Analytics ────────────────
        // ─── Savings Domain Events → Transaction & Ledger Reconciliation ───────
        // Events that carry a SavingsTransaction (excludes GoalCompleted which is status-only)
        $reconcileEvents = [
            SavingsFunded::class,
            SavingsWithdrawn::class,
            LockCreated::class,
            LockMatured::class,
            RoundUpCaptured::class,
        ];

        $savingsEvents = [
            SavingsFunded::class,
            SavingsWithdrawn::class,
            LockCreated::class,
            LockMatured::class,
            GoalCompleted::class,
            RoundUpCaptured::class,
        ];

        foreach ($reconcileEvents as $event) {
            Event::listen($event, RecordSavingsTransactionListener::class);
        }

        foreach ($savingsEvents as $event) {
            Event::listen($event, SendSavingsNotification::class);
            Event::listen($event, UpdateSavingsAnalytics::class);
        }

        // ─── Scheduled Jobs ───────────────────────────────────────────────────
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
            // Daily at 00:05 — interest accrual for BlocFlex, BlocGoal, BlocRound
            $schedule->job(AccrueDailyInterestJob::class)->dailyAt('00:05')->withoutOverlapping();

            // Daily at 00:10 — process matured BlocLock plans
            $schedule->job(ProcessMaturityJob::class)->dailyAt('00:10')->withoutOverlapping();

            // Daily at 09:00 — process auto-save contributions (BlocGoal)
            $schedule->job(ProcessAutoSaveJob::class)->dailyAt('09:00')->withoutOverlapping();

            // Weekly on Sunday at 02:00 — savings ledger reconciliation
            $schedule->job(ReconcileSavingsLedgerJob::class)->weeklyOn(0, '02:00')->withoutOverlapping();
        });
    }
}
