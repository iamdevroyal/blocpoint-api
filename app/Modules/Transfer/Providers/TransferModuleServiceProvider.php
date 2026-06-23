<?php

namespace App\Modules\Transfer\Providers;

use App\Modules\Transfer\Events\TransferCompleted;
use App\Modules\Transfer\Listeners\PostLedgerOnTransferCompleted;
use App\Modules\Transfer\Listeners\SendReceiptOnTransferCompleted;
use App\Modules\Transfer\Repositories\EloquentTransferRepository;
use App\Modules\Transfer\Repositories\TransferRepositoryInterface;
use App\Modules\Transfer\Services\BeneficiaryService;
use App\Modules\Transfer\Services\NipService;
use App\Modules\Transfer\Services\TransferService;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

/**
 * Registers Transfer module bindings, services, and event-listener mappings.
 */
class TransferModuleServiceProvider extends ServiceProvider
{
    /**
     * Register bindings and services.
     */
    public function register(): void
    {
        $this->app->bind(TransferRepositoryInterface::class, EloquentTransferRepository::class);
        $this->app->singleton(NipService::class);
        $this->app->singleton(BeneficiaryService::class);
        $this->app->singleton(TransferService::class);
    }

    /**
     * Bootstrap event listeners.
     */
    public function boot(): void
    {
        Event::listen(TransferCompleted::class, PostLedgerOnTransferCompleted::class);
        Event::listen(TransferCompleted::class, SendReceiptOnTransferCompleted::class);
    }
}
