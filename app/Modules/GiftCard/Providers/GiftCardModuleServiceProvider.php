<?php

namespace App\Modules\GiftCard\Providers;

use App\Modules\GiftCard\Events\GiftCardOrdered;
use App\Modules\GiftCard\Listeners\SendGiftCardReceiptListener;
use App\Modules\GiftCard\Repositories\EloquentGiftCardRepository;
use App\Modules\GiftCard\Repositories\GiftCardRepositoryInterface;
use App\Modules\GiftCard\Services\GiftCardService;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

class GiftCardModuleServiceProvider extends ServiceProvider
{
    /**
     * Event → listener mappings local to the GiftCard module.
     *
     * @var array<class-string, array<int, class-string>>
     */
    protected array $listen = [
        GiftCardOrdered::class => [
            SendGiftCardReceiptListener::class,
        ],
    ];
    /**
     * Register module bindings.
     */
    public function register(): void
    {
        // Repository binding
        $this->app->bind(
            GiftCardRepositoryInterface::class,
            EloquentGiftCardRepository::class
        );

        // Service binding (singleton — stateless service, safe to share)
        $this->app->singleton(GiftCardService::class);
    }

    /**
     * Boot hook — add any module boot tasks here in future.
     */
    public function boot(): void
    {
        // Register module-specific event listeners
        foreach ($this->listen as $event => $listeners) {
            foreach ($listeners as $listener) {
                Event::listen($event, $listener);
            }
        }
    }
}
