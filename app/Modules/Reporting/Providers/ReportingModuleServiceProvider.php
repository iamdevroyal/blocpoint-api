<?php

namespace App\Modules\Reporting\Providers;

use Illuminate\Support\ServiceProvider;
use Illuminate\Console\Scheduling\Schedule;
use App\Modules\Reporting\Repositories\ReportRepositoryInterface;
use App\Modules\Reporting\Repositories\EloquentReportRepository;
use App\Modules\Reporting\Repositories\ReportScheduleRepositoryInterface;
use App\Modules\Reporting\Repositories\EloquentReportScheduleRepository;

class ReportingModuleServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(ReportRepositoryInterface::class , EloquentReportRepository::class);
        $this->app->bind(ReportScheduleRepositoryInterface::class , EloquentReportScheduleRepository::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {

        $this->app->booted(function () {
            // Wait for the app to boot, then register the scheduled command
            $this->app->call([$this, 'scheduleReportingJobs']);
        });
    }

    /**
     * Define the module's scheduled jobs.
     */
    public function scheduleReportingJobs(\Illuminate\Console\Scheduling\Schedule $schedule): void
    {
        // Check for due report schedules every minute
        $schedule->command('reporting:process-schedules')->everyMinute()->withoutOverlapping();
    }
}
