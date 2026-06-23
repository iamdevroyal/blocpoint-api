<?php

namespace App\Modules\Compliance\Providers;

use App\Modules\Compliance\Console\Commands\MarkOverdueTaxSummariesCommand;
use App\Modules\Compliance\Console\Commands\ProcessAutoRemittancesCommand;
use App\Modules\Compliance\Console\Commands\SendMonthlySummaryCommand;
use App\Modules\Compliance\Console\Commands\SendTaxRemindersCommand;
use App\Modules\Compliance\Events\IncomeRecorded;
use App\Modules\Compliance\Events\TaxSubmittedToFIRS;
use App\Modules\Compliance\Listeners\EvaluateTransactionTax;
use App\Modules\Compliance\Listeners\RecordCommissionIncomeListener;
use App\Modules\Compliance\Listeners\RecordGiftCardMarginListener;
use App\Modules\Compliance\Listeners\RecordStablecoinProfitListener;
use App\Modules\Compliance\Listeners\RecordWalletAdjustmentListener;
use App\Modules\Compliance\Listeners\SendFIRSConfirmationListener;
use App\Modules\Compliance\Listeners\UpdateTaxSummaryListener;
use App\Modules\Compliance\Repositories\EloquentTaxRepository;
use App\Modules\Compliance\Repositories\TaxRepositoryInterface;
use App\Modules\Compliance\Services\DigitalAssetGainService;
use App\Modules\Compliance\Services\EmtlCalculator;
use App\Modules\Compliance\Services\FIRSIntegrationService;
use App\Modules\Compliance\Services\TaxCalculationService;
use App\Modules\Compliance\Services\TaxComplianceService;
use App\Modules\Compliance\Services\TaxEngine;
use App\Modules\Compliance\Services\TaxReportService;
use App\Modules\Compliance\Services\TaxTrackingService;
use App\Modules\Compliance\Services\VatCalculator;
use App\Modules\GiftCard\Events\GiftCardOrdered;
use App\Modules\Stablecoin\Events\StablecoinOrderCompleted;
use App\Modules\Transaction\Events\TransactionCreated;
use App\Modules\Transaction\Events\TransactionCompleted;
use App\Modules\Wallet\Events\WalletAdjustmentPerformed;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Support\Providers\EventServiceProvider;

/**
 * ComplianceModuleServiceProvider — Bootstraps the Compliance module.
 *
 * Binds the TaxRepositoryInterface to its Eloquent implementation,
 * registers all services as singletons, wires domain events to listeners,
 * and schedules the tax automation commands.
 */
class ComplianceModuleServiceProvider extends EventServiceProvider
{
    /**
     * Domain event → listener mapping.
     *
     * @var array<string, array<string>>
     */
    protected $listen = [
        // ── Fee-level tax evaluation (VAT + EMTL) ─────────────────────────────
        TransactionCreated::class => [
            // NOTE: TaxEngine is called directly in TransactionService before debit
            // EvaluateTransactionTax listener is kept here as a safety net / async path
            EvaluateTransactionTax::class,
        ],

        // ── Cross-module taxable income signals ───────────────────────────────
        TransactionCompleted::class => [
            RecordCommissionIncomeListener::class,
        ],
        GiftCardOrdered::class => [
            RecordGiftCardMarginListener::class,
        ],
        StablecoinOrderCompleted::class => [
            RecordStablecoinProfitListener::class,
        ],
        WalletAdjustmentPerformed::class => [
            RecordWalletAdjustmentListener::class,
        ],

        IncomeRecorded::class => [
            UpdateTaxSummaryListener::class,
        ],
        TaxSubmittedToFIRS::class => [
            SendFIRSConfirmationListener::class,
        ],
    ];

    /**
     * Register module services and bind the repository interface.
     *
     * @return void
     */
    public function register(): void
    {
        // Bind the repository interface to its Eloquent implementation.
        // To migrate to a microservice, swap EloquentTaxRepository for
        // a HttpTaxRepository that calls the new service.
        $this->app->bind(TaxRepositoryInterface::class, EloquentTaxRepository::class);

        // Register core tax services as singletons for efficient reuse.
        $this->app->singleton(VatCalculator::class);
        $this->app->singleton(EmtlCalculator::class);
        $this->app->singleton(TaxEngine::class);
        $this->app->singleton(DigitalAssetGainService::class);

        // Register existing services as singletons.
        $this->app->singleton(TaxCalculationService::class);
        $this->app->singleton(TaxTrackingService::class);
        $this->app->singleton(TaxReportService::class);
        $this->app->singleton(FIRSIntegrationService::class);
        $this->app->singleton(TaxComplianceService::class);
    }

    /**
     * Bootstrap event listeners and scheduled commands.
     *
     * @return void
     */
    public function boot(): void
    {
        parent::boot();

        // Register console commands
        if ($this->app->runningInConsole()) {
            $this->commands([
                SendTaxRemindersCommand::class,
                SendMonthlySummaryCommand::class,
                MarkOverdueTaxSummariesCommand::class,
                ProcessAutoRemittancesCommand::class,
            ]);
        }

        // Schedule commands via the Laravel scheduler
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
            // Daily: check for and mark overdue summaries + notify agents
            $schedule->command('tax:mark-overdue')
                ->dailyAt('08:00')
                ->withoutOverlapping()
                ->runInBackground();

            // Daily: send 7-day payment reminders
            $schedule->command('tax:send-reminders')
                ->dailyAt('09:00')
                ->withoutOverlapping()
                ->runInBackground();

            // Monthly on the 1st: send monthly summary emails
            $schedule->command('tax:send-monthly-summaries')
                ->monthlyOn(1, '08:00')
                ->withoutOverlapping()
                ->runInBackground();

            // Daily early-morning: auto-remit due summaries for auto-remit agents
            $schedule->command('tax:auto-remit-due')
                ->dailyAt('06:00')
                ->withoutOverlapping()
                ->runInBackground();
        });
    }
}
