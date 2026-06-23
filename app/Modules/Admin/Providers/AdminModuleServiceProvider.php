<?php

namespace App\Modules\Admin\Providers;

use App\Modules\Admin\Events\AdminUserCreated;
use App\Modules\Admin\Events\ConfigUpdated;
use App\Modules\Admin\Events\RoleAssigned;
use App\Modules\Admin\Events\WalletAdjusted;
use App\Modules\Admin\Listeners\WriteAuditLogListener;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Admin\Models\SystemConfig;
use App\Modules\Admin\Policies\AdminUserPolicy;
use App\Modules\Admin\Policies\ConfigPolicy;
use App\Modules\Admin\Policies\KycPolicy;
use App\Modules\Admin\Policies\TransactionPolicy;
use App\Modules\Admin\Repositories\EloquentWaitlistRepository;
use App\Modules\Admin\Repositories\WaitlistRepositoryInterface;
use App\Modules\Admin\Services\AdminService;
use App\Modules\Admin\Services\AuditService;
use App\Modules\Admin\Services\ConfigService;
use App\Modules\Admin\Services\RoleService;
use App\Modules\Admin\Services\WaitlistService;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AdminModuleServiceProvider extends ServiceProvider
{
    /**
     * Register Admin module services as singletons.
     */
    public function register(): void
    {
        $this->app->singleton(AdminService::class);
        $this->app->singleton(RoleService::class);
        $this->app->singleton(AuditService::class);
        $this->app->singleton(ConfigService::class);
        $this->app->singleton(WaitlistService::class);

        // Repositories
        $this->app->bind(WaitlistRepositoryInterface::class, EloquentWaitlistRepository::class);
    }

    /**
     * Bootstrap the Admin module — events, policies, and gate definitions.
     */
    public function boot(): void
    {
        $this->registerEventListeners();
        $this->registerPolicies();
    }

    /**
     * Register all Admin module event → listener mappings.
     *
     * Uses named listener methods (handle*) so one listener class
     * handles multiple events cleanly.
     *
     * @return void
     */
    protected function registerEventListeners(): void
    {
        Event::listen(
            AdminUserCreated::class,
            [WriteAuditLogListener::class, 'handleAdminUserCreated']
        );

        Event::listen(
            RoleAssigned::class,
            [WriteAuditLogListener::class, 'handleRoleAssigned']
        );

        Event::listen(
            ConfigUpdated::class,
            [WriteAuditLogListener::class, 'handleConfigUpdated']
        );

        Event::listen(
            WalletAdjusted::class,
            [WriteAuditLogListener::class, 'handleWalletAdjusted']
        );

        Event::listen(
            \App\Modules\Lending\Events\LoanWrittenOff::class,
            [WriteAuditLogListener::class, 'handleLoanWrittenOff']
        );
    }

    /**
     * Register Gate policies for Admin module resources.
     *
     * KycPolicy and TransactionPolicy are registered here because
     * the Admin module owns the RBAC definitions, even though the
     * controllers live in the Agent and Transaction domain modules.
     *
     * @return void
     */
    protected function registerPolicies(): void
    {
        Gate::policy(AdminUser::class, AdminUserPolicy::class);
        Gate::policy(SystemConfig::class, ConfigPolicy::class);

        // Cross-module policies: Admin module owns permission definitions
        Gate::define('kyc.approve',          fn (AdminUser $admin) => $admin->hasPermission('kyc.approve'));
        Gate::define('kyc.reject',           fn (AdminUser $admin) => $admin->hasPermission('kyc.reject'));
        Gate::define('kyc.view',             fn (AdminUser $admin) => $admin->hasPermission('kyc.view'));
        Gate::define('agents.view',          fn (AdminUser $admin) => $admin->hasPermission('agents.view'));
        Gate::define('agents.suspend',       fn (AdminUser $admin) => $admin->hasPermission('agents.suspend'));
        Gate::define('transactions.view',    fn (AdminUser $admin) => $admin->hasPermission('transactions.view'));
        Gate::define('transactions.reverse', fn (AdminUser $admin) => $admin->hasPermission('transactions.reverse'));
        Gate::define('config.view',          fn (AdminUser $admin) => $admin->hasPermission('config.view'));
        Gate::define('config.update',        fn (AdminUser $admin) => $admin->hasPermission('config.update'));
        Gate::define('risk.view',            fn (AdminUser $admin) => $admin->hasPermission('risk.view'));
        Gate::define('risk.resolve',         fn (AdminUser $admin) => $admin->hasPermission('risk.resolve'));
        Gate::define('audit.view',           fn (AdminUser $admin) => $admin->hasPermission('audit.view'));
    }
}
