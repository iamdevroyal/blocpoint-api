<?php
namespace App\Modules\Admin\Routes;

use App\Modules\Admin\Http\Controllers\AdminUserController;
use App\Modules\Admin\Http\Controllers\AuditLogController;
use App\Modules\Admin\Http\Controllers\ConfigController;
use App\Modules\Admin\Http\Controllers\DashboardController;
use App\Modules\Admin\Http\Controllers\AdminWaitlistController;
use App\Modules\Admin\Http\Controllers\PublicWaitlistController;
use App\Modules\Admin\Http\Controllers\RoleController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Admin Module Routes
|--------------------------------------------------------------------------
|
| All admin-module-specific operations: user management, RBAC, audit logs,
| system config, and the dashboard.
|
| Protection: auth:sanctum ensures a valid Sanctum token is present.
|             admin.token ensures that token has the 'role:admin' ability,
|             blocking agents from accessing these endpoints even if they
|             somehow obtain a valid agent Bearer token.
|
*/

// ─── Public Waitlist Route ──────────────────────────────────────────────────
Route::post('waitlist/join', [PublicWaitlistController::class, 'join'])->name('waitlist.join');

// ─── Protected Admin Routes ─────────────────────────────────────────────────
Route::middleware(['auth:sanctum', 'admin.token', 'throttle:60,1'])->prefix('admin')->group(function () {

    // Dashboard — system-wide metrics overview
    Route::get('dashboard', [DashboardController::class, 'index']);

    // ─── Admin User Management (super_admin only via AdminUserPolicy) ──────
    Route::prefix('users')->group(function () {
        Route::get('/',                        [AdminUserController::class, 'index']);
        Route::post('/',                       [AdminUserController::class, 'store']);
        Route::get('{adminUser}',              [AdminUserController::class, 'show']);
        Route::put('{adminUser}',              [AdminUserController::class, 'update']);
        Route::post('{adminUser}/suspend',     [AdminUserController::class, 'suspend']);
        Route::post('{adminUser}/activate',    [AdminUserController::class, 'activate']);
        Route::post('{adminUser}/roles',       [AdminUserController::class, 'assignRole']);
        Route::delete('{adminUser}/roles',     [AdminUserController::class, 'revokeRole']);
    });

    // ─── RBAC Role Management (super_admin only) ───────────────────────────
    Route::prefix('roles')->group(function () {
        Route::get('/',                        [RoleController::class, 'index']);
        Route::post('/',                       [RoleController::class, 'store']);
        Route::put('{role}',                   [RoleController::class, 'update']);
        Route::post('{role}/permissions',      [RoleController::class, 'syncPermissions']);
    });

    // ─── Audit Logs (any authenticated admin) ─────────────────────────────
    Route::prefix('audit-logs')->group(function () {
        Route::get('/',                        [AuditLogController::class, 'index']);
        Route::get('{subjectType}/{subjectId}',[AuditLogController::class, 'forSubject']);
    });

    // ─── System Config (super_admin only via ConfigPolicy) ────────────────
    Route::prefix('config')->group(function () {
        Route::get('/',            [ConfigController::class, 'index']);           // GET    /admin/config?group=fee
        Route::post('/',           [ConfigController::class, 'store']);           // POST   /admin/config  (create key)
        Route::put('{key}',        [ConfigController::class, 'update']);          // PUT    /admin/config/{key}
        Route::post('flush-cache', [ConfigController::class, 'flushPricingCache']); // POST /admin/config/flush-cache
    });

    // ─── Waitlist Management (any authenticated admin) ─────────────────────
    Route::prefix('waitlist')->group(function () {
        Route::get('/',               [AdminWaitlistController::class, 'index']);   // GET    /admin/waitlist
        Route::patch('{waitlist}',    [AdminWaitlistController::class, 'update']);  // PATCH  /admin/waitlist/{id}
        Route::delete('{waitlist}',   [AdminWaitlistController::class, 'destroy']); // DELETE /admin/waitlist/{id}
    });
});
