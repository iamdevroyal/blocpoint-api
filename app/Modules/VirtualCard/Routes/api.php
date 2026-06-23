<?php

use App\Modules\VirtualCard\Http\Controllers\CardholderController;
use App\Modules\VirtualCard\Http\Controllers\CardWebhookController;
use App\Modules\VirtualCard\Http\Controllers\VirtualCardController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| VirtualCard Module Routes
|--------------------------------------------------------------------------
|
| NOTE: ModuleServiceProvider auto-loads this file under the 'api' middleware
| group with a 'api/v1' prefix applied. Routes here should NOT repeat that prefix.
|
| Webhook is excluded from CSRF via bootstrap/app.php validateCsrfTokens.
|
*/

// ── Public Webhook Route ──────────────────────────────────────────────────────
// No auth middleware — verified via AES-256 x-webhook-signature header internally.
Route::post('/webhooks/bridgecard', [CardWebhookController::class, 'handle'])
    ->name('webhooks.bridgecard');

// ── Cardholder KYC ───────────────────────────────────────────────────────────
Route::middleware(['auth:sanctum'])
    ->prefix('cards/cardholder')
    ->name('cardholder.')
    ->group(function () {
        Route::post('register', [CardholderController::class, 'register'])->name('register');
        Route::get('details',  [CardholderController::class, 'show'])->name('show');
    });

// ── Card Routes ───────────────────────────────────────────────────────────────
Route::middleware(['auth:sanctum'])
    ->prefix('cards')
    ->name('cards.')
    ->group(function () {
        Route::get('fx-rate', [VirtualCardController::class, 'fxRate'])->name('fx-rate');
        Route::get('/',       [VirtualCardController::class, 'index'])->name('index');
        Route::post('/',      [VirtualCardController::class, 'store'])
            ->middleware('idempotent')
            ->name('store');

        Route::prefix('{card}')->group(function () {
            Route::get('/',            [VirtualCardController::class, 'show'])->name('show');
            Route::post('token',       [VirtualCardController::class, 'generateToken'])->name('token');
            Route::patch('fund',       [VirtualCardController::class, 'fund'])
                ->middleware('idempotent')
                ->name('fund');
            Route::patch('unload',     [VirtualCardController::class, 'unload'])
                ->middleware('idempotent')
                ->name('unload');
            Route::patch('freeze',     [VirtualCardController::class, 'freeze'])->name('freeze');
            Route::patch('unfreeze',   [VirtualCardController::class, 'unfreeze'])->name('unfreeze');
            Route::delete('/',         [VirtualCardController::class, 'destroy'])->name('destroy');
            Route::get('transactions', [VirtualCardController::class, 'transactions'])->name('transactions');
        });
    });
