<?php

namespace App\Modules\Stablecoin\Routes;

use App\Modules\Stablecoin\Http\Controllers\StablecoinController;
use App\Modules\Stablecoin\Http\Controllers\WebhookController;
use App\Modules\Stablecoin\Http\Controllers\RemittanceController;
use App\Modules\Stablecoin\Http\Controllers\Admin\AdminStablecoinController;
use Illuminate\Support\Facades\Route;

// Authenticated stablecoin routes (buy/sell/quote)
Route::middleware('auth:sanctum')->prefix('stablecoins')->group(function () {
    Route::post('quote', [StablecoinController::class, 'getQuote']);
    Route::post('buy',   [StablecoinController::class, 'placeBuyOrder'])->middleware('idempotent');
    Route::post('sell',  [StablecoinController::class, 'placeSellOrder'])->middleware('idempotent');
    Route::get('orders',      [StablecoinController::class, 'index']);
    Route::get('orders/{id}', [StablecoinController::class, 'show']);
});

// Authenticated remittance routes (cross-border send via Yellow Card Payments API)
Route::middleware('auth:sanctum')->prefix('remittance')->group(function () {
    Route::get('countries',           [RemittanceController::class, 'countries']);  // GET list of supported countries
    Route::get('channels',            [RemittanceController::class, 'channels']);   // GET channels for country
    Route::get('rates',               [RemittanceController::class, 'rates']);      // GET live exchange rates
    Route::post('send',               [RemittanceController::class, 'send'])->middleware('idempotent');      // Step 1: submit quote
    Route::post('{id}/accept',        [RemittanceController::class, 'accept']);     // Step 2: accept after PIN
    Route::get('orders',              [RemittanceController::class, 'index']);      // Order history
    Route::get('orders/{id}',         [RemittanceController::class, 'show']);       // Single order
});

// Public webhook (HMAC-verified inside controller)
Route::post('webhooks/yellowcard', [WebhookController::class, 'yellowcard']);

// Admin-facing stablecoin order routes
Route::middleware(['auth:admin'])->prefix('admin/stablecoins')->group(function () {
    Route::get('orders',      [AdminStablecoinController::class, 'index']);
    Route::get('orders/{id}', [AdminStablecoinController::class, 'show']);
});

