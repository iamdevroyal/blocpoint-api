<?php

use App\Modules\GiftCard\Http\Controllers\Admin\GiftCardAdminController;
use App\Modules\GiftCard\Http\Controllers\GiftCardController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| GiftCard Module Routes
|--------------------------------------------------------------------------
|
| Agent-facing: browse catalog, purchase, view order history.
| Admin-facing: create products, upload inventory, toggle status.
|
*/

// ── Agent Routes ──────────────────────────────────────────────────────────
Route::middleware('auth:sanctum')->prefix('gift-cards')->group(function () {
    Route::get('/', [GiftCardController::class, 'index']);  // GET  /api/v1/gift-cards
    Route::post('/purchase', [GiftCardController::class, 'store'])
        ->middleware('idempotent');                          // POST /api/v1/gift-cards/purchase
    Route::get('/orders', [GiftCardController::class, 'myOrders']); // GET  /api/v1/gift-cards/orders
});

// ── Admin Routes ──────────────────────────────────────────────────────────
Route::middleware(['auth:sanctum', 'admin'])->prefix('admin/gift-cards')->group(function () {
    Route::get('/', [GiftCardAdminController::class, 'index']);   // GET  /api/v1/admin/gift-cards
    Route::post('/', [GiftCardAdminController::class, 'store']);  // POST /api/v1/admin/gift-cards
    Route::post('/{id}/upload-inventory', [GiftCardAdminController::class, 'uploadInventory']); // Upload codes
    Route::patch('/{id}/toggle-status', [GiftCardAdminController::class, 'toggleStatus']);      // Toggle active
    Route::get('/orders', [GiftCardAdminController::class, 'orders']); // GET /api/v1/admin/gift-cards/orders
});
