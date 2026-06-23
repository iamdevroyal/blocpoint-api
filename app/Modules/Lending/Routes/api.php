<?php

use App\Modules\Lending\Http\Controllers\AdminLendingController;
use App\Modules\Lending\Http\Controllers\LendingController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Lending API Routes
|--------------------------------------------------------------------------
*/

// Agent-facing routes
Route::middleware(['auth:sanctum'])->prefix('lending')->group(function () {
    Route::get('/eligibility', [LendingController::class, 'checkEligibility']);
    Route::get('/loans',       [LendingController::class, 'index']);
    Route::post('/apply',      [LendingController::class, 'applyForLoan']);
    Route::post('/loans/{id}/repay', [LendingController::class, 'repayLoan']);
});

// Admin-facing routes
Route::middleware(['auth:admin'])->prefix('admin/lending')->group(function () {
    Route::get('/',                      [AdminLendingController::class, 'index']);
    Route::get('/{id}',                  [AdminLendingController::class, 'show']);
    Route::post('/{id}/approve',         [AdminLendingController::class, 'approve']);
    Route::post('/{id}/reject',          [AdminLendingController::class, 'reject']);
    Route::post('/loans/{id}/write-off', [AdminLendingController::class, 'writeOff']);
});

