<?php

use Illuminate\Support\Facades\Route;
use App\Modules\Ledger\Http\Controllers\LedgerController;

/*
|--------------------------------------------------------------------------
| Ledger Module API Routes (Admin only)
|--------------------------------------------------------------------------
*/

Route::middleware(['auth:admin'])->prefix('admin/ledger')->group(function () {

    // View all ledger entries for a given correlation ID
    Route::get('/correlation/{correlationId}', [LedgerController::class, 'byCorrelation'])
        ->name('ledger.by-correlation');

    // View all ledger lines for a given wallet
    Route::get('/wallet/{walletId}', [LedgerController::class, 'byWallet'])
        ->name('ledger.by-wallet');

    // View a single ledger entry + its lines
    Route::get('/entries/{entryId}', [LedgerController::class, 'show'])
        ->name('ledger.show');
});
