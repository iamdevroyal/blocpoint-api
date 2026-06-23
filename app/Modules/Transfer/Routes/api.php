<?php

namespace App\Modules\Transfer\Routes;

use App\Modules\Transfer\Http\Controllers\BeneficiaryController;
use App\Modules\Transfer\Http\Controllers\TransferController;
use App\Modules\Transfer\Http\Controllers\Admin\AdminTransferController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:sanctum')->prefix('transfers')->group(function () {
    // NIP (external) transfers
    Route::post('resolve-account', [TransferController::class, 'resolveAccount']);
    Route::post('/', [TransferController::class, 'store'])->middleware('idempotent');
    Route::get('{id}', [TransferController::class, 'show']);
    Route::post('{id}/reverse', [TransferController::class, 'requestReversal']);

    // Internal (P2P) transfers
    Route::post('resolve-internal', [TransferController::class, 'resolveInternal']);
    Route::post('internal', [TransferController::class, 'storeInternal'])->middleware('idempotent');

    // Beneficiaries
    Route::prefix('beneficiaries')->group(function () {
        Route::get('/', [BeneficiaryController::class, 'index']);
        Route::post('/', [BeneficiaryController::class, 'store']);
        Route::patch('{id}/favorite', [BeneficiaryController::class, 'toggleFavorite']);
        Route::delete('{id}', [BeneficiaryController::class, 'destroy']);
    });
});

// Admin-facing transfer routes
Route::middleware('auth:admin')->prefix('api/v1/admin/transfers')->group(function () {
    Route::get('/', [AdminTransferController::class, 'index']);
    Route::get('{id}', [AdminTransferController::class, 'show']);
    Route::post('{id}/reverse', [AdminTransferController::class, 'reverse']);
});
