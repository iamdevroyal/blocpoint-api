<?php

use App\Modules\Conversion\Http\Controllers\AdminConversionController;
use App\Modules\Conversion\Http\Controllers\ConversionController;
use Illuminate\Support\Facades\Route;

/**
 * Conversion module routes.
 *
 * ModuleServiceProvider wraps these with 'api' middleware and 'api/v1' prefix.
 * Agent routes are additionally protected by 'auth:sanctum' here — same pattern as all modules.
 * Admin routes use 'auth:admin'.
 */

// ── Agent-facing ──────────────────────────────────────────────────────────────

Route::middleware('auth:sanctum')->group(function () {

    // GET /api/v1/conversions/quote?from=NGN&to=KES&amount=5000
    Route::get('/conversions/quote', [ConversionController::class, 'quote']);

    // GET /api/v1/conversions — paginated history for the authenticated agent
    Route::get('/conversions', [ConversionController::class, 'index']);

    // POST /api/v1/conversions — execute a conversion (idempotent via idempotency_key)
    Route::post('/conversions', [ConversionController::class, 'store'])
        ->middleware('throttle:10,1');
});

// ── Admin-facing ──────────────────────────────────────────────────────────────

Route::middleware('auth:admin')->group(function () {
    // GET /api/v1/admin/conversions — all conversions, filterable + paginated
    Route::get('/admin/conversions', [AdminConversionController::class, 'index']);

    // GET /api/v1/admin/conversions/agent/{agentId} — by specific agent
    Route::get('/admin/conversions/agent/{agentId}', [AdminConversionController::class, 'byAgent']);

    // GET /api/v1/admin/conversions/ref/{reference} — single by reference
    Route::get('/admin/conversions/ref/{reference}', [AdminConversionController::class, 'show']);
});
