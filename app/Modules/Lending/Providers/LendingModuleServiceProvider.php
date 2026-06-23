<?php

namespace App\Modules\Lending\Providers;

use App\Modules\Lending\Events\LoanApproved;
use App\Modules\Lending\Events\LoanRepaymentInitiated;
use App\Modules\Lending\Events\LoanDefaulted;
use App\Modules\Lending\Listeners\SendLoanStatusNotificationListener;
use App\Modules\Lending\Listeners\DisburseLoanListener;
use App\Modules\Lending\Listeners\ProcessRepaymentListener;
use App\Modules\Lending\Repositories\EloquentLoanRepaymentRepository;
use App\Modules\Lending\Repositories\EloquentLoanRepository;
use App\Modules\Lending\Repositories\LoanRepaymentRepositoryInterface;
use App\Modules\Lending\Repositories\LoanRepositoryInterface;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class LendingModuleServiceProvider extends ServiceProvider
{
    /**
     * Map events to custom listeners specifically for this module.
     */
    protected array $listen = [
        LoanApproved::class => [
            DisburseLoanListener::class,
            [SendLoanStatusNotificationListener::class, 'onApproved'],
        ],
        LoanRepaymentInitiated::class => [
            ProcessRepaymentListener::class,
        ],
        LoanDefaulted::class => [
            [SendLoanStatusNotificationListener::class, 'onDefaulted'],
        ],
    ];

    public function register(): void
    {
        // Bind repositories
        $this->app->bind(LoanRepositoryInterface::class, EloquentLoanRepository::class);
        $this->app->bind(LoanRepaymentRepositoryInterface::class, EloquentLoanRepaymentRepository::class);
    }

    public function boot(): void
    {
        // Load migrations
        $this->loadMigrationsFrom(__DIR__ . '/../Database/Migrations');

        // Load API Routes
        if (file_exists(__DIR__ . '/../Routes/api.php')) {
            $this->loadRoutesFrom(__DIR__ . '/../Routes/api.php');
        }

        // Register Event Listeners
        foreach ($this->listen as $event => $listeners) {
            foreach ($listeners as $listener) {
                Event::listen($event, $listener);
            }
        }

        // Schedule daily check for overdue loans
        $this->app->booted(function () {
            $schedule = $this->app->make(Schedule::class);
            $schedule->call(function () {
                app(\App\Modules\Lending\Services\LendingService::class)->checkOverdueLoans();
            })->daily();
        });
    }
}
