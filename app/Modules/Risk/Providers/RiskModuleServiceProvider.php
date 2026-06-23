<?php

namespace App\Modules\Risk\Providers;

use App\Modules\Risk\Services\RiskService;
use App\Modules\Risk\Services\AmlService;
use App\Modules\Risk\Services\FraudService;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\Event;

class RiskModuleServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(RiskService::class);
        $this->app->singleton(AmlService::class);
        $this->app->singleton(FraudService::class);

        $this->app->bind(
            \App\Modules\Risk\Repositories\RiskRepositoryInterface::class,
            \App\Modules\Risk\Repositories\EloquentRiskRepository::class
        );

        $this->app->bind(
            \App\Modules\Risk\Repositories\AmlRepositoryInterface::class,
            \App\Modules\Risk\Repositories\EloquentAmlRepository::class
        );

        $this->app->bind(
            \App\Modules\Risk\Repositories\FraudRepositoryInterface::class,
            \App\Modules\Risk\Repositories\EloquentFraudRepository::class
        );
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__ . '/../Database/Migrations');

        // Event listener hooks
        Event::listen(
            \App\Modules\Transaction\Events\TransactionCreated::class,
            \App\Modules\Risk\Listeners\EvaluateTransactionRiskListener::class
        );
    }
}
