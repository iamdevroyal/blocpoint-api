<?php

namespace App\Modules\Agent\Providers;

use App\Modules\Agent\Events\KycApproved;
use App\Modules\Agent\Events\KycRejected;
use App\Modules\Agent\Events\KycSubmitted;
use App\Modules\Agent\Events\TierUpgraded;
use App\Modules\Agent\Listeners\ReferralRewardListener;
use App\Modules\Agent\Listeners\SendKycApprovedNotificationListener;
use App\Modules\Agent\Listeners\SendKycRejectedNotificationListener;
use App\Modules\Agent\Listeners\SendKycSubmittedNotificationListener;
use App\Modules\Agent\Listeners\SendTierUpgradedNotificationListener;
use App\Modules\Agent\Repositories\AgentRepositoryInterface;
use App\Modules\Agent\Repositories\EloquentAgentRepository;
use App\Modules\Agent\Services\AgentService;
use App\Modules\Agent\Services\KycService;
use App\Modules\Agent\Services\TierService;
use App\Modules\Wallet\Events\WalletCredited;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

/**
 * AgentModuleServiceProvider
 *
 * Registers all Agent module bindings, singletons, and event → listener mappings.
 * Auto-discovered by ModuleServiceProvider via directory scan.
 */
class AgentModuleServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     *
     * Binds the repository interface to the Eloquent implementation.
     * Register services as singletons so they share state within a request.
     *
     * @return void
     */
    public function register(): void
    {
        // Repository binding — swap EloquentAgentRepository → KotlinAgentRepository to extract
        $this->app->bind(AgentRepositoryInterface::class, EloquentAgentRepository::class);

        // Services: singleton per request lifecycle
        $this->app->singleton(AgentService::class);
        $this->app->singleton(KycService::class);
        $this->app->singleton(TierService::class);
    }

    /**
     * Bootstrap any application services.
     *
     * Wire domain events to their listeners. All KYC notification listeners
     * implement ShouldQueue and run in the background.
     *
     * @return void
     */
    public function boot(): void
    {
        // KYC lifecycle events → agent notification listeners
        Event::listen(KycSubmitted::class, SendKycSubmittedNotificationListener::class);
        Event::listen(KycApproved::class,  SendKycApprovedNotificationListener::class);
        Event::listen(KycRejected::class,  SendKycRejectedNotificationListener::class);

        // TierUpgraded — notify agent of their new tier limits
        Event::listen(TierUpgraded::class, SendTierUpgradedNotificationListener::class);

        // Referral reward — credit ₦500 to referrer on first wallet funding
        Event::listen(WalletCredited::class, ReferralRewardListener::class);
    }
}
