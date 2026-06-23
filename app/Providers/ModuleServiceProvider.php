<?php

namespace App\Providers;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * Automatically discovers and registers all domain modules.
 *
 * Scans app/Modules/ for:
 * - Routes/api.php  → registers API routes with api/v1 prefix
 * - Database/Migrations/ → registers migration paths
 * - Providers/ → registers module-specific service providers
 */
class ModuleServiceProvider extends ServiceProvider
{
    /**
     * Register module service providers and migration paths.
     *
     * @return void
     */
    public function register(): void
    {
        $modulesPath = app_path('Modules');

        if (! File::isDirectory($modulesPath)) {
            return;
        }

        $modules = File::directories($modulesPath);

        foreach ($modules as $modulePath) {
            // Register module-specific service providers
            $providersPath = $modulePath . DIRECTORY_SEPARATOR . 'Providers';
            if (File::isDirectory($providersPath)) {
                foreach (File::files($providersPath) as $providerFile) {
                    $providerClass = $this->getClassFromFile($providerFile->getPathname(), $modulePath);
                    // Only register actual ServiceProvider subclasses (exclude API providers, factories, etc.)
                    if ($providerClass && class_exists($providerClass)
                        && is_subclass_of($providerClass, \Illuminate\Support\ServiceProvider::class)) {
                        $this->app->register($providerClass);
                    }
                }
            }

            // Register module migrations
            $migrationsPath = $modulePath . DIRECTORY_SEPARATOR . 'Database' . DIRECTORY_SEPARATOR . 'Migrations';
            if (File::isDirectory($migrationsPath)) {
                $this->loadMigrationsFrom($migrationsPath);
            }
        }
    }

    /**
     * Bootstrap module routes.
     *
     * @return void
     */
    public function boot(): void
    {
        $modulesPath = app_path('Modules');

        if (! File::isDirectory($modulesPath)) {
            return;
        }

        $modules = File::directories($modulesPath);

        foreach ($modules as $modulePath) {
            // Register module API routes with the same v1 prefix as the main API routes
            $routesFile = $modulePath . DIRECTORY_SEPARATOR . 'Routes' . DIRECTORY_SEPARATOR . 'api.php';
            if (File::exists($routesFile)) {
                Route::middleware('api')
                    ->prefix('api/v1')
                    ->group($routesFile);
            }
        }
    }

    /**
     * Derive the fully qualified class name from a PHP file path.
     *
     * @param  string  $filePath    Absolute path to the PHP file
     * @param  string  $modulePath  Absolute path to the module directory
     * @return string|null
     */
    private function getClassFromFile(string $filePath, string $modulePath): ?string
    {
        $moduleName = basename($modulePath);
        $relativePath = str_replace($modulePath . DIRECTORY_SEPARATOR, '', $filePath);
        $relativePath = str_replace('.php', '', $relativePath);
        $relativePath = str_replace(DIRECTORY_SEPARATOR, '\\', $relativePath);

        return 'App\\Modules\\' . $moduleName . '\\' . $relativePath;
    }
}
