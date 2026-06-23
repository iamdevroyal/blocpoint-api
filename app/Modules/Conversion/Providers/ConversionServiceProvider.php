<?php

namespace App\Modules\Conversion\Providers;

use Illuminate\Support\ServiceProvider;

/**
 * Conversion module service provider.
 * Routes are auto-loaded by ModuleServiceProvider (which scans all module Routes/api.php files).
 * Auth middleware is applied inside the routes file itself — same pattern as all other modules.
 */
class ConversionServiceProvider extends ServiceProvider
{
    /**
     * Bootstrap module services.
     */
    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__ . '/../Database/Migrations');
    }
}
