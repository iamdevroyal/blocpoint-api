<?php

namespace App\Modules\VirtualCard\Providers;

use App\Modules\VirtualCard\Contracts\VirtualCardProviderInterface;
use App\Modules\VirtualCard\Listeners\SendNotificationOnCardEvent;
use App\Modules\VirtualCard\Repositories\EloquentVirtualCardRepository;
use App\Modules\VirtualCard\Repositories\VirtualCardRepositoryInterface;
use App\Modules\VirtualCard\Services\CardEncryptionService;
use App\Modules\VirtualCard\Services\CardholderService;
use App\Modules\VirtualCard\Services\CardTransactionService;
use App\Modules\VirtualCard\Services\FxRateService;
use App\Modules\VirtualCard\Services\VirtualCardService;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

/**
 * VirtualCard Module Service Provider.
 *
 * Registered automatically by ModuleServiceProvider which scans all Providers/
 * directories within app/Modules/. This provider:
 *   - Binds the repository interface to the Eloquent implementation
 *   - Binds the card provider interface via the factory (reads VIRTUAL_CARD_PROVIDER env var)
 *   - Registers domain services as singletons
 *   - Subscribes the SendNotificationOnCardEvent listener to all card events
 *   - Merges config/virtualcard.php
 */
class VirtualCardServiceProvider extends ServiceProvider
{
    /**
     * Register all VirtualCard module service bindings.
     *
     * Uses the factory pattern for provider binding so that Bridgecard can be
     * swapped for any future provider without changing any business logic.
     *
     * @return void
     */
    public function register(): void
    {
        // ── Repository binding ─────────────────────────────────────────────────
        $this->app->bind(
            VirtualCardRepositoryInterface::class,
            EloquentVirtualCardRepository::class
        );

        // ── Provider abstraction binding ───────────────────────────────────────
        // VirtualCardProviderFactory reads VIRTUAL_CARD_PROVIDER to select implementation
        $this->app->bind(VirtualCardProviderInterface::class, function () {
            return VirtualCardProviderFactory::make();
        });

        // ── Service singletons ─────────────────────────────────────────────────
        // Singletons ensure FX rate cache and encryption service are not reinstantiated per-request
        $this->app->singleton(CardEncryptionService::class);
        $this->app->singleton(FxRateService::class);
        $this->app->singleton(CardholderService::class);
        $this->app->singleton(VirtualCardService::class);
        $this->app->singleton(CardTransactionService::class);

        // ── Config merge ───────────────────────────────────────────────────────
        $this->mergeConfigFrom(
            base_path('config/virtualcard.php'),
            'virtualcard'
        );
    }

    /**
     * Bootstrap VirtualCard module services (event subscribers, observers, etc).
     *
     * @return void
     */
    public function boot(): void
    {
        // ── Event subscriber registration ──────────────────────────────────────
        // SendNotificationOnCardEvent subscribes itself to all 16 card events
        Event::subscribe(SendNotificationOnCardEvent::class);
    }
}
