<?php

use App\Modules\Savings\Http\Controllers\Admin\AdminSavingsController;
use App\Modules\Savings\Http\Controllers\BlocFlexController;
use App\Modules\Savings\Http\Controllers\BlocGoalController;
use App\Modules\Savings\Http\Controllers\BlocLockController;
use App\Modules\Savings\Http\Controllers\BlocRoundController;
use App\Modules\Savings\Http\Controllers\SavingsController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Savings Module Routes
|--------------------------------------------------------------------------
|
| All routes are auto-prefixed with `/api/v1` by ModuleServiceProvider.
| User routes are protected by auth:sanctum with rate limiting.
| Admin routes are protected by auth:admin middleware.
|
*/

// ─── User-Facing Routes ────────────────────────────────────────────────────────

Route::middleware(['auth:sanctum', 'throttle:100,1'])->prefix('savings')->group(function () {

    // Overview & Products
    Route::get('overview',      [SavingsController::class, 'overview']);
    Route::get('products',      [SavingsController::class, 'products']);
    Route::get('transactions',  [SavingsController::class, 'transactions']);
    Route::get('vaults',        [SavingsController::class, 'vaults']);

    // BlocFlex (Liquid Savings)
    Route::prefix('blocflex')->group(function () {
        Route::get('/',        [BlocFlexController::class, 'show']);
        Route::post('fund',    [BlocFlexController::class, 'fund']);
        Route::post('withdraw',[BlocFlexController::class, 'withdraw']);
        Route::get('history',  [BlocFlexController::class, 'history']);
    });

    // BlocLock (Time-Locked Savings)
    Route::prefix('bloclock')->group(function () {
        Route::get('plans',         [BlocLockController::class, 'plans']);
        Route::post('create',       [BlocLockController::class, 'create']);
        Route::post('break',        [BlocLockController::class, 'breakPlan']);
        Route::get('{planRef}',     [BlocLockController::class, 'show']);
    });

    // BlocGoal (Goal-Based Savings)
    Route::prefix('blocgoal')->group(function () {
        Route::get('plans',              [BlocGoalController::class, 'plans']);
        Route::post('create',            [BlocGoalController::class, 'create']);
        Route::post('fund',              [BlocGoalController::class, 'fund']);
        Route::post('withdraw',          [BlocGoalController::class, 'withdraw']);
        Route::post('toggle-autosave',   [BlocGoalController::class, 'toggleAutoSave']);
        Route::post('extend',            [BlocGoalController::class, 'extendGoal']); // extend target date / re-activate expired
        Route::get('{goalRef}',          [BlocGoalController::class, 'show']);
    });

    // BlocRound (Save-as-You-Transact)
    Route::prefix('blocround')->group(function () {
        Route::get('rules',          [BlocRoundController::class, 'rules']);
        Route::post('rules',         [BlocRoundController::class, 'create']);
        Route::put('rules',          [BlocRoundController::class, 'update']);
        Route::post('toggle',        [BlocRoundController::class, 'toggle']);
        Route::post('toggle-trigger',[BlocRoundController::class, 'toggleTrigger']);
        Route::get('history',        [BlocRoundController::class, 'history']);
    });
});

// ─── Admin Routes ─────────────────────────────────────────────────────────────

Route::middleware(['auth:admin'])->prefix('admin/savings')->group(function () {
    Route::get('dashboard',                          [AdminSavingsController::class, 'dashboard']);
    Route::get('products',                           [AdminSavingsController::class, 'products']);
    Route::put('products/{code}',                    [AdminSavingsController::class, 'updateProduct']);
    Route::get('vaults',                             [AdminSavingsController::class, 'vaults']);
    Route::post('vaults/{vaultRef}/freeze',          [AdminSavingsController::class, 'freezeVault']);
    Route::post('vaults/{vaultRef}/unfreeze',        [AdminSavingsController::class, 'unfreezeVault']);
    Route::get('transactions',                       [AdminSavingsController::class, 'transactions']);
    Route::get('yield-ledger',                       [AdminSavingsController::class, 'yieldLedger']);
});
