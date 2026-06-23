<?php

namespace App\Modules\Auth\Providers;

use App\Modules\Auth\Events\AdminLoggedIn;
use App\Modules\Auth\Events\AgentLoggedIn;
use App\Modules\Auth\Events\AgentRegistered;
use App\Modules\Auth\Events\DeviceRegistered;
use App\Modules\Auth\Events\SuspiciousLoginDetected;
use App\Modules\Auth\Listeners\LogAdminLoginListener;
use App\Modules\Auth\Listeners\LogSuspiciousLoginListener;
use App\Modules\Auth\Listeners\SendDeviceRegistrationAlertListener;
use App\Modules\Auth\Listeners\SendLoginActivityNotificationListener;
use App\Modules\Auth\Listeners\SendLoginAlertListener;
use App\Modules\Auth\Listeners\SendWelcomeEmailListener;
use App\Modules\Auth\Listeners\UpdateDeviceLastActiveListener;
use App\Modules\Auth\Services\AdminAuthService;
use App\Modules\Auth\Services\AuthService;
use App\Modules\Auth\Services\DeviceService;
use App\Modules\Auth\Services\OtpService;
use App\Modules\Auth\Services\PlayIntegrityService;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

class AuthModuleServiceProvider extends ServiceProvider
{
    /**
     * Register services and bind interfaces.
     */
    public function register(): void
    {
        $this->app->singleton(AuthService::class);
        $this->app->singleton(DeviceService::class);
        $this->app->singleton(PlayIntegrityService::class);
        $this->app->singleton(OtpService::class);
        $this->app->singleton(AdminAuthService::class);
    }

    /**
     * Bootstrap the module — register event listeners.
     */
    public function boot(): void
    {
        $this->registerEventListeners();
    }

    /**
     * Map all Auth module events to their listeners.
     *
     * @return void
     */
    protected function registerEventListeners(): void
    {
        /**
         * AgentLoggedIn — update device last_active_at + create in-app login activity record.
         * Fired for both full login (phone+PIN) and quick login (PIN-only).
         */
        Event::listen(AgentLoggedIn::class, UpdateDeviceLastActiveListener::class);
        Event::listen(AgentLoggedIn::class, SendLoginActivityNotificationListener::class);

        /**
         * SuspiciousLoginDetected — log and email alert when a login
         * comes from a new device on an account that already has devices.
         */
        Event::listen(SuspiciousLoginDetected::class, LogSuspiciousLoginListener::class);
        Event::listen(SuspiciousLoginDetected::class, SendLoginAlertListener::class);

        /**
         * AgentRegistered — send welcome email on new account creation.
         */
        Event::listen(AgentRegistered::class, SendWelcomeEmailListener::class);

        /**
         * DeviceRegistered — notify the agent that a new device was linked.
         * This is a critical security signal.
         */
        Event::listen(DeviceRegistered::class, SendDeviceRegistrationAlertListener::class);

        /**
         * AdminLoggedIn — write an audit trail entry for every admin login.
         */
        Event::listen(AdminLoggedIn::class, LogAdminLoginListener::class);
    }

}
