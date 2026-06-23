<?php

namespace App\Modules\Ledger\Providers;

use App\Modules\Ledger\Repositories\EloquentLedgerRepository;
use App\Modules\Ledger\Repositories\LedgerRepositoryInterface;
use App\Modules\Ledger\Services\LedgerService;
use Illuminate\Support\ServiceProvider;

/**
 * Registers the Ledger module's services and bindings.
 */
class LedgerModuleServiceProvider extends ServiceProvider
{
    /**
     * Register the ledger repository binding and service.
     */
    public function register(): void
    {
        // Bind the interface to the Eloquent implementation
        $this->app->bind(
            LedgerRepositoryInterface::class,
            EloquentLedgerRepository::class
        );

        // Singleton service (stateless — safe)
        $this->app->singleton(LedgerService::class);
    }

    /**
     * Bootstrap the module's migrations.
     */
    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__ . '/../Database/Migrations');
    }
}
