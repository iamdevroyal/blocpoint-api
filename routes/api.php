<?php

use Illuminate\Support\Facades\Route;

/* |-------------------------------------------------------------------------- | API Routes |-------------------------------------------------------------------------- | | All API routes are prefixed with /api/v1 and loaded via bootstrap/app.php. | Module-specific routes are auto-registered by ModuleServiceProvider. | */

// Health check
Route::get('/health', function () {
    return response()->json([
    'status' => 'ok',
    'service' => 'blocpoint-api',
    'version' => '1.0.0',
    'timestamp' => now()->toIso8601String(),
    ]);
});

// Deployment webhook
Route::get('/system/deploy', [\App\Http\Controllers\DeployController::class, 'run']);

// Manual queue trigger (helpful for shared hosting)
Route::get('/system/queue', [\App\Http\Controllers\DeployController::class, 'queue']);

