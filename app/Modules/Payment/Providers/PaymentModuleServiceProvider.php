<?php

namespace App\Modules\Payment\Providers;

use App\Modules\Payment\Events\PaymentCompleted;
use App\Modules\Payment\Listeners\CreditWalletOnPaymentCompleted;
use App\Modules\Payment\Repositories\EloquentPaymentRepository;
use App\Modules\Payment\Repositories\PaymentRepositoryInterface;
use App\Modules\Payment\Services\PaymentService;
use App\Modules\Payment\Services\SoftPosClient;
use App\Modules\Payment\Services\SoftPOSService;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

/**
 * Registers Payment module bindings, services, and event-listener mappings.
 */
class PaymentModuleServiceProvider extends ServiceProvider
{
    /**
     * Register bindings and services.
     */
    public function register(): void
    {
        $this->app->bind(PaymentRepositoryInterface::class, EloquentPaymentRepository::class);
        $this->app->singleton(SoftPosClient::class);
        $this->app->singleton(PaymentService::class);
        $this->app->singleton(SoftPOSService::class);
    }

    /**
     * Bootstrap event listeners.
     */
    public function boot(): void
    {
        Event::listen(PaymentCompleted::class, CreditWalletOnPaymentCompleted::class);
    }
}
