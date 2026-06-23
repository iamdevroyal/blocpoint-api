<?php

namespace App\Modules\Wallet\Routes;

use App\Modules\Wallet\Http\Controllers\WalletController;
use App\Modules\Wallet\Http\Controllers\Admin\AdminWalletController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Wallet Module API Routes
|--------------------------------------------------------------------------
*/

Route::middleware('auth:sanctum')->prefix('wallets')->group(function () {

    // List all wallets for the authenticated agent
    Route::get('/', [WalletController::class, 'index'])->name('wallets.index');

    // ── Specific named routes MUST come before /{currency} wildcard ──

    // Available currencies for new wallet creation
    Route::get('available-currencies', [WalletController::class, 'availableCurrencies'])->name('wallets.available-currencies');

    // Resolve a wallet by wallet_tag — for P2P send recipient lookup
    // e.g. GET /wallets/resolve?tag=BLP-FX9K2-NGN
    Route::get('resolve', [WalletController::class, 'resolveByTag'])->name('wallets.resolve');

    // ── Create a new currency wallet ──
    Route::post('/', [WalletController::class, 'store'])->name('wallets.store');

    // ── Per-currency routes (wildcard last) ──

    // Get a specific wallet by currency
    Route::get('/{currency}', [WalletController::class, 'show'])->name('wallets.show');

    // Get balance breakdown for a wallet
    Route::get('/{currency}/balance', [WalletController::class, 'balance'])->name('wallets.balance');

    // Get active holds on a wallet
    Route::get('/{currency}/holds', [WalletController::class, 'holds'])->name('wallets.holds');
});

// Admin-facing wallet routes (admin DB guard, core data access)
Route::middleware('auth:admin')->prefix('api/v1/admin/wallets')->group(function () {
    Route::get('/', [AdminWalletController::class, 'index']);
    Route::get('{id}', [AdminWalletController::class, 'show']);
    Route::post('{id}/adjust', [AdminWalletController::class, 'adjust']);
});
