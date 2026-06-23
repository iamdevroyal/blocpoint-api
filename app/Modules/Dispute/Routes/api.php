<?php

use App\Modules\Dispute\Http\Controllers\AdminDisputeController;
use App\Modules\Dispute\Http\Controllers\DisputeController;
use Illuminate\Support\Facades\Route;

/**
 * Dispute Module Routes
 *
 * Provides APIs for both Agents (opening/viewing their own disputes)
 * and Admins (assigning, resolving, and closing cases).
 */

// ─── Agent-Facing Endpoints ───────────────────────────────────────────────
Route::middleware(['auth:sanctum'])->prefix('disputes')->group(function () {
    Route::get('/', [DisputeController::class, 'index']);
    Route::post('/', [DisputeController::class, 'store']);
    Route::get('/{id}', [DisputeController::class, 'show']);
    Route::post('/{id}/messages', [DisputeController::class, 'addMessage']);
});

// ─── Admin-Facing Endpoints ───────────────────────────────────────────────
// We use the auth:admin guard specifically to ensure only admin users can access these
Route::middleware(['auth:admin'])->prefix('admin/disputes')->group(function () {
    Route::get('/', [AdminDisputeController::class, 'index']);
    Route::get('/{id}', [AdminDisputeController::class, 'show']);
    Route::post('/{id}/assign', [AdminDisputeController::class, 'assign']);
    Route::post('/{id}/resolve', [AdminDisputeController::class, 'resolve']);
    Route::post('/{id}/close', [AdminDisputeController::class, 'close']);
    Route::post('/{id}/messages', [AdminDisputeController::class, 'addMessage']);
});
