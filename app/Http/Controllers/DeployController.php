<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;

class DeployController extends Controller
{
    /**
     * Run deployment commands (Migrations, Seeders, Caches).
     * Protected by DEPLOYMENT_SECRET token.
     */
    public function run(Request $request)
    {
        // Read strictly from config() so it survives config:cache
        $secret = config('services.deployment.secret');

        if (empty($secret)) {
            return response()->json([
                'success' => false,
                'error' => 'Deployment secret is not configured on the server. Please set DEPLOYMENT_SECRET in .env.'
            ], 403);
        }

        // Accept token via Bearer Auth Header OR query parameter `?token=...`
        if ($request->bearerToken() !== $secret && $request->query('token') !== $secret) {
            return response()->json([
                'success' => false,
                'error' => 'Unauthorized. Invalid deployment token.'
            ], 401);
        }

        $logs = [];

        try {
            // 1. Clear just the configuration cache to ensure fresh .env variables are loaded
            Artisan::call('config:clear');
            $logs[] = "Config Clear output:\n" . Artisan::output();

            // 2. Migrate Database (force bypasses production prompt)
            // This safely applies any new migrations you uploaded without touching existing data.
            Artisan::call('migrate', ['--force' => true]);
            $logs[] = "Migrate output:\n" . Artisan::output();

            // 3. Run Seeders (DatabaseSeeder will call all registered seeders)
            // Idempotent seeders ensure fresh configurations/roles are seamlessly applied.
            Artisan::call('db:seed', ['--force' => true]);
            $logs[] = "Seed output:\n" . Artisan::output();

            // 4. Wisely wipe the old application cache now that migrations are safely applied
            Artisan::call('optimize:clear');
            $logs[] = "Optimize Clear output:\n" . Artisan::output();

            // 4. Optimize and rebuild (Cache config, routes, views, events) for maximum performance
            Artisan::call('optimize');
            $logs[] = "Optimize output:\n" . Artisan::output();

            Log::info('Deployment webhook completed successfully.', ['ip' => $request->ip()]);

            return response()->json([
                'success' => true,
                'message' => 'Deployment commands executed successfully.',
                'logs'    => $logs
            ]);

        } catch (\Exception $e) {
            Log::error('Deployment webhook failed: ' . $e->getMessage(), [
                'trace' => $e->getTraceAsString()
            ]);

            return response()->json([
                'success' => false,
                'error'   => 'Deployment failed: ' . $e->getMessage(),
                'logs'    => $logs
            ], 500);
        }
    }

    /**
     * Manually trigger the queue worker (Stop When Empty).
     * Useful for shared hosting where standard workers aren't persistent.
     */
    public function queue(Request $request)
    {
        $secret = config('services.deployment.secret');
        if ($request->bearerToken() !== $secret && $request->query('token') !== $secret) {
            return response()->json(['success' => false, 'error' => 'Unauthorized'], 401);
        }

        try {
            // --stop-when-empty ensures it doesn't hang the HTTP request forever
            Artisan::call('queue:work', ['--stop-when-empty' => true]);
            
            return response()->json([
                'success' => true,
                'message' => 'Queue worker finished processing current jobs.',
                'output'  => Artisan::output()
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'error'   => $e->getMessage()
            ], 500);
        }
    }
}
