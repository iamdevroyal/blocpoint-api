<?php

namespace App\Modules\Transaction\Routes;

use App\Modules\Transaction\Http\Controllers\TransactionController;
use App\Modules\Transaction\Http\Controllers\Admin\AdminTransactionController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:sanctum')->prefix('transactions')->group(function () {
    Route::get('/',        [TransactionController::class, 'index']);
    Route::get('export',   [TransactionController::class, 'export']);  // CSV download
    Route::get('{id}',     [TransactionController::class, 'show']);
});

// Admin-facing transaction routes
Route::middleware('auth:admin')->prefix('api/v1/admin/transactions')->group(function () {
    Route::get('/', [AdminTransactionController::class, 'index']);
    Route::get('{id}', [AdminTransactionController::class, 'show']);
});
