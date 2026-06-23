<?php

namespace App\Modules\Stablecoin\Providers;

use App\Modules\Stablecoin\Repositories\EloquentStablecoinRepository;
use App\Modules\Stablecoin\Repositories\StablecoinRepositoryInterface;
use App\Modules\Stablecoin\Services\HmacService;
use App\Modules\Stablecoin\Services\RemittanceService;
use App\Modules\Stablecoin\Services\StablecoinService;
use App\Modules\Stablecoin\Services\YellowCardClient;
use App\Modules\Stablecoin\Events\StablecoinOrderCompleted;
use App\Modules\Stablecoin\Listeners\SendStablecoinReceiptListener;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\Event;

/**
 * Registers Stablecoin module bindings and services.
 */
class StablecoinModuleServiceProvider extends ServiceProvider
{
    /**
     * Module event → listener mappings.
     *
     * @var array<class-string, array<int, class-string>>
     */
    protected array $listen = [
        StablecoinOrderCompleted::class => [
            SendStablecoinReceiptListener::class,
        ],
    ];
    /**
     * Register bindings and services.
     */
    public function register(): void
    {
        $this->app->bind(StablecoinRepositoryInterface::class, EloquentStablecoinRepository::class);
        $this->app->singleton(YellowCardClient::class);
        $this->app->singleton(HmacService::class);
        $this->app->singleton(StablecoinService::class);
        $this->app->singleton(RemittanceService::class);
    }

    /**
     * Bootstrap event listeners.
     */
    public function boot(): void
    {
        // Register Stablecoin-specific event listeners
        foreach ($this->listen as $event => $listeners) {
            foreach ($listeners as $listener) {
                Event::listen($event, $listener);
            }
        }
    }
}
