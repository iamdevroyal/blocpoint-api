<?php

namespace App\Modules\Auth\Routes;

use App\Modules\Auth\Http\Controllers\AdminAuthController;
use App\Modules\Auth\Http\Controllers\AuthController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Agent Authentication Routes (Sanctum token-based)
|--------------------------------------------------------------------------
*/
Route::prefix('auth')->group(function () {

    // OTP onboarding (phone verification)
    Route::middleware('throttle:5,1')->group(function () {
        Route::post('request-otp', [AuthController::class, 'requestOtp']);
        Route::post('verify-otp', [AuthController::class, 'verifyOtp']);
        Route::post('setup-pin', [AuthController::class, 'setupPin']);

        // Forgot-PIN flow (unauthenticated — uses same OTP + otp_token pattern)
        Route::post('forgot-pin', [AuthController::class, 'forgotPin']);
        Route::post('reset-pin',  [AuthController::class, 'resetPin']);
    });

    // Public routes with strict throttling for brute-force prevention
    Route::middleware('throttle:5,1')->group(function () {
        Route::post('login', [AuthController::class, 'login']);
        Route::post('quick-login', [AuthController::class, 'quickLogin']);
    });

    // Registration: 5 req/min per IP (stricter — prevent account farming)
    Route::post('register', [AuthController::class, 'register'])
        ->middleware('throttle:5,1');

    // Protected routes — valid Sanctum token required
    Route::middleware('auth:sanctum')->group(function () {
        Route::get('me', [AuthController::class, 'me']);
        Route::post('logout', [AuthController::class, 'logout']);
        Route::post('change-pin', [AuthController::class, 'changePin'])
            ->middleware('throttle:5,1');

        // Refresh: 20 req/min — clients can rotate tokens frequently
        Route::post('refresh', [AuthController::class, 'refresh'])
            ->middleware('throttle:20,1');
    });
});

/*
|--------------------------------------------------------------------------
| Admin Authentication Routes (Sanctum Bearer token-based)
|--------------------------------------------------------------------------
|
| All admin auth routes use Bearer tokens (migrated from session cookies
| to support cross-domain deployments without CSRF/cookie issues).
|
| 2FA flow:
|   POST /admin/auth/login       → credential check → returns pre-auth token
|                                   (ability:2fa_pending, 5 min) if 2FA enabled
|                                   OR full token (role:admin) if 2FA disabled
|   POST /admin/auth/2fa/verify  → accepts pre-auth token → returns full token
|
*/
Route::prefix('admin/auth')->group(function () {

    // Strict throttle on admin login: 5 req/min per IP
    Route::middleware('throttle:5,1')->group(function () {
        Route::post('login', [AdminAuthController::class, 'login']);
    });

    // 2FA verify — requires the pre-auth token with ability:2fa_pending
    // throttle:5,1 prevents TOTP brute-force
    Route::middleware(['auth:sanctum', 'ability:2fa_pending', 'throttle:5,1'])
        ->post('2fa/verify', [AdminAuthController::class, 'verifyTwoFactor']);

    // Protected admin self-service routes — full admin token required
    Route::middleware(['auth:sanctum', 'admin.token'])->group(function () {
        Route::get('me',          [AdminAuthController::class, 'me']);
        Route::post('logout',     [AdminAuthController::class, 'logout']);
        Route::post('2fa/enable', [AdminAuthController::class, 'enableTwoFactor']);
    });
});
