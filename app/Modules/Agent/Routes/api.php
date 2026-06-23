<?php

use App\Modules\Agent\Http\Controllers\AgentController;
use App\Modules\Agent\Http\Controllers\KycController;
use App\Modules\Agent\Http\Controllers\ReferralController;
use App\Modules\Agent\Http\Controllers\SettingsController;
use App\Modules\Agent\Http\Controllers\Admin\AgentAdminController;
use App\Modules\Agent\Http\Controllers\Admin\KycAdminController;
use App\Modules\Agent\Http\Controllers\Admin\ReferralAdminController;
use Illuminate\Support\Facades\Route;


/*
|--------------------------------------------------------------------------
| Agent Module API Routes
|--------------------------------------------------------------------------
|
| All routes require Sanctum authentication (auth:sanctum middleware).
| Standard throttle: 60 requests / minute per agent.
| KYC submission is throttled more strictly: 5 / min to prevent abuse.
|
*/

Route::middleware(['auth:sanctum', 'throttle:60,1'])->prefix('agents')->group(function () {

    // ─── Agent Profile ────────────────────────────────────────────────────────
    Route::get('me', [AgentController::class, 'me']);
    Route::put('profile', [AgentController::class, 'updateProfile']);
    Route::get('tier', [AgentController::class, 'tier']);

    // ─── Referrals ────────────────────────────────────────────────────────────
    Route::get('referrals', [ReferralController::class, 'stats']); // GET referral code + stats

    // ─── Settings ──────────────────────────────────────────────────────
    Route::prefix('settings')->group(function () {
        Route::get('/', [SettingsController::class, 'show']);
        Route::put('notifications', [SettingsController::class, 'updateNotifications']);
        Route::put('security', [SettingsController::class, 'updateSecurity']);
        Route::put('tax', [SettingsController::class, 'updateTax']);
        Route::post('pos-pin/reset', [SettingsController::class, 'resetPosPin']);
    });

    // ─── KYC ──────────────────────────────────────────────────────────────────
    Route::prefix('kyc')->group(function () {
        // List available upgrade tiers
        Route::get('tiers', [KycController::class, 'tiers']);

        // Submit a new KYC case (stricter throttle — file uploads)
        Route::middleware('throttle:5,1')->post('/', [KycController::class, 'submit']);

        // List all cases for the authenticated agent
        Route::get('/', [KycController::class, 'cases']);

        // Get details of a specific case
        Route::get('{caseId}', [KycController::class, 'status']);
    });
});

/*
|--------------------------------------------------------------------------
| Admin-Scoped Routes for Agent Module
|--------------------------------------------------------------------------
|
| Accessed by back-office dashboard users.
|
*/

Route::middleware(['auth:admin', 'throttle:60,1'])->prefix('admin')->group(function () {

    // ─── Agents Management ────────────────────────────────────────────────────
    Route::prefix('agents')->group(function () {
        Route::get('/', [\App\Modules\Agent\Http\Controllers\Admin\AgentAdminController::class, 'index']);
        Route::get('{agent}', [\App\Modules\Agent\Http\Controllers\Admin\AgentAdminController::class, 'show']);
        Route::post('{agent}/suspend', [\App\Modules\Agent\Http\Controllers\Admin\AgentAdminController::class, 'suspend']);
        Route::post('{agent}/activate', [\App\Modules\Agent\Http\Controllers\Admin\AgentAdminController::class, 'activate']);
    });

    // ─── KYC Case Review ──────────────────────────────────────────────────────
    Route::prefix('kyc')->group(function () {
        Route::get('/', [KycAdminController::class, 'index']);
        Route::get('{caseId}', [KycAdminController::class, 'show']);
        Route::post('{caseId}/approve', [KycAdminController::class, 'approve']);
        Route::post('{caseId}/reject', [KycAdminController::class, 'reject']);
    });

    // ─── Referral Oversight ───────────────────────────────────────────────────
    Route::prefix('referrals')->group(function () {
        Route::get('/', [ReferralAdminController::class, 'index']);                    // List all referred agents
        Route::get('{agentId}/stats', [ReferralAdminController::class, 'agentStats']); // Agent referral stats
        Route::post('{agentId}/void-reward', [ReferralAdminController::class, 'voidReward']); // Void a reward
    });

});
