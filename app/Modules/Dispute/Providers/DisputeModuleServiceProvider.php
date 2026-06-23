<?php

namespace App\Modules\Dispute\Providers;

use App\Modules\Dispute\Events\DisputeClosed;
use App\Modules\Dispute\Events\DisputeOpened;
use App\Modules\Dispute\Events\DisputeResolved;
use App\Modules\Dispute\Listeners\NotifyAgentDisputeOpenedListener;
use App\Modules\Dispute\Listeners\NotifyAgentDisputeResolvedListener;
use App\Modules\Dispute\Listeners\WriteDisputeAuditLogListener;
use App\Modules\Dispute\Repositories\DisputeRepositoryInterface;
use App\Modules\Dispute\Repositories\EloquentDisputeRepository;
use App\Modules\Dispute\Services\DisputeService;
use App\Modules\Dispute\Services\RefundService;
use App\Modules\Dispute\Services\ResolutionService;
use Illuminate\Foundation\Support\Providers\EventServiceProvider;

class DisputeModuleServiceProvider extends EventServiceProvider
{
    /**
     * Domain event → listener mapping for the Dispute module.
     *
     * @var array<string, array<string>>
     */
    protected $listen = [
        DisputeOpened::class => [
            NotifyAgentDisputeOpenedListener::class,
            WriteDisputeAuditLogListener::class . '@handleDisputeOpened',
        ],
        DisputeResolved::class => [
            NotifyAgentDisputeResolvedListener::class,
            WriteDisputeAuditLogListener::class . '@handleDisputeResolved',
        ],
        DisputeClosed::class => [
            WriteDisputeAuditLogListener::class . '@handleDisputeClosed',
        ],
    ];

    /**
     * Register module services and bind the repository interface.
     *
     * @return void
     */
    public function register(): void
    {
        // Bind the repository interface to its Eloquent implementation
        $this->app->bind(DisputeRepositoryInterface::class, EloquentDisputeRepository::class);

        // Register domain services as singletons
        $this->app->singleton(DisputeService::class);
        $this->app->singleton(ResolutionService::class);
        $this->app->singleton(RefundService::class);
    }

    /**
     * Bootstrap any application services.
     *
     * @return void
     */
    public function boot(): void
    {
        // Parent boot method registers the events/listeners above
        parent::boot();

        // Load the API routes for this module
        $this->loadRoutesFrom(__DIR__ . '/../Routes/api.php');
    }
}
