<?php

namespace App\Modules\Transaction\Providers;

use App\Modules\Transaction\Events\TransactionCompleted;
use App\Modules\Transaction\Listeners\BustTransactionCacheListener;
use App\Modules\Transaction\Repositories\TransactionRepositoryInterface;
use App\Modules\Transaction\Repositories\EloquentTransactionRepository;
use App\Modules\Transaction\Services\TransactionService;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

class TransactionModuleServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(TransactionRepositoryInterface::class, EloquentTransactionRepository::class);
        $this->app->singleton(TransactionService::class);
    }

    /**
     * Bootstrap any application services.
     * Register event listeners for cache-busting side-effects.
     */
    public function boot(): void
    {
        // Bust transaction history + notification cache when a txn completes
        Event::listen(
            TransactionCompleted::class,
            BustTransactionCacheListener::class
        );
    }
}
