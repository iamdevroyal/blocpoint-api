<?php

use Illuminate\Support\Facades\Route;
use App\Modules\Reporting\Http\Controllers\ReportingController;
use App\Modules\Reporting\Http\Controllers\AdminReportingController;

/*
|--------------------------------------------------------------------------
| System Reporting Routes
|--------------------------------------------------------------------------
*/

Route::prefix('v1/reporting')->middleware(['auth:sanctum'])->group(function () {
    // Agent-facing paths
    Route::get('analytics', [ReportingController::class, 'analytics']);
    Route::get('reports', [ReportingController::class, 'index']);
    Route::post('reports', [ReportingController::class, 'store']);
    Route::get('reports/{report}/download', [ReportingController::class, 'download'])->name('reporting.download');
});

Route::prefix('v1/admin/reporting')->middleware(['auth:sanctum', 'type.admin'])->group(function () {
    // Admin-facing paths
    Route::get('analytics', [AdminReportingController::class, 'analytics']);
    Route::get('reports', [AdminReportingController::class, 'index']);
    Route::post('reports', [AdminReportingController::class, 'store']);
    Route::get('reports/{report}/download', [AdminReportingController::class, 'download'])->name('admin.reporting.download');
});
