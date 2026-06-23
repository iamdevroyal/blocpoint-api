<?php

namespace App\Modules\Payment\Routes;

use App\Modules\Payment\Http\Controllers\PaymentController;
use App\Modules\Payment\Http\Controllers\Admin\AdminPaymentController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:sanctum')->prefix('payments')->group(function () {
    Route::post('intent', [PaymentController::class, 'createIntent'])->middleware('idempotent');
    Route::get('{intentId}', [PaymentController::class, 'show']);
    Route::post('{intentId}/confirm', [PaymentController::class, 'confirm']);
    Route::post('{intentId}/cancel', [PaymentController::class, 'cancel']);
});

// Admin-facing payment routes
Route::middleware('auth:admin')->prefix('admin/payments')->group(function () {
    Route::get('/', [AdminPaymentController::class, 'index']);
    Route::get('{id}', [AdminPaymentController::class, 'show']);
});
