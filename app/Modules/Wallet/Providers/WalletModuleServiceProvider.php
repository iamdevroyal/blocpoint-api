<?php

namespace App\Modules\Wallet\Providers;

use App\Modules\Wallet\Events\WalletCredited;
use App\Modules\Wallet\Listeners\CreateAgentWalletListener;
use App\Modules\Wallet\Listeners\SendWalletCreditAlertListener;
use App\Modules\Wallet\Repositories\WalletRepositoryInterface;
use App\Modules\Wallet\Repositories\EloquentWalletRepository;
use App\Modules\Wallet\Services\WalletService;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

class WalletModuleServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(WalletRepositoryInterface::class, EloquentWalletRepository::class);
        $this->app->singleton(WalletService::class);
    }

    /**
     * Bootstrap event listeners.
     *
     * - AgentCreated → CreateAgentWalletListener (provisions default NGN wallet)
     * - WalletCredited → SendWalletCreditAlertListener (email + in-app credit alert)
     */
    public function boot(): void
    {
        Event::listen(
            \App\Modules\Agent\Events\AgentCreated::class,
            CreateAgentWalletListener::class
        );

        // Notify agent via email + in-app when funds arrive
        Event::listen(WalletCredited::class, SendWalletCreditAlertListener::class);
    }
}
