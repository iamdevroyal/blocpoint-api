<?php

namespace App\Modules\Notification\Providers;

use App\Modules\Notification\Repositories\EloquentNotificationRepository;
use App\Modules\Notification\Repositories\NotificationRepositoryInterface;
use App\Modules\Notification\Services\NotificationService;
use App\Modules\Notification\Services\PushService;
use App\Modules\Notification\Services\SmsService;
use Illuminate\Support\ServiceProvider;

/**
 * Registers Notification module bindings and services.
 */
class NotificationModuleServiceProvider extends ServiceProvider
{
    /**
     * Register bindings and services.
     */
    public function register(): void
    {
        $this->app->bind(NotificationRepositoryInterface::class, EloquentNotificationRepository::class);
        $this->app->singleton(SmsService::class);
        $this->app->singleton(PushService::class);
        $this->app->singleton(NotificationService::class);
    }

    /**
     * Bootstrap event listeners.
     * Cross-module listeners are registered here since Notification is the subscriber.
     */
    public function boot(): void
    {
        // Cross-module event listeners are mostly registered in their owning modules:
        // - TransferCompleted           → SendReceiptOnTransferCompleted (Transfer module)
        // - PaymentCompleted            → CreditWalletOnPaymentCompleted (Payment module)
        // - DisputeResolved             → NotifyAgentDisputeResolvedListener (Dispute module, email channel)
        //
        // For new domains (e.g. Stablecoin, GiftCard, Lending), prefer adding
        // listeners in those modules that call NotificationService so that
        // notifications always flow through this module.
    }
}
