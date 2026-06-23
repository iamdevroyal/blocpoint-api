<?php

use Illuminate\Support\Facades\Route;
use App\Modules\Risk\Http\Controllers\Admin\RiskRuleController;
use App\Modules\Risk\Http\Controllers\Admin\AmlAlertController;
use App\Modules\Risk\Http\Controllers\Admin\FraudCaseController;

// Admin Risk Routes
Route::prefix('admin/risk')->middleware(['api', 'auth:sanctum', 'role:super_admin|compliance_officer'])->group(function () {
    
    // Risk Rules Mapping
    Route::apiResource('rules', RiskRuleController::class);

    // AML Alerts Mapping
    Route::get('aml/alerts', [AmlAlertController::class, 'index']);
    Route::get('aml/alerts/{alert}', [AmlAlertController::class, 'show']);
    Route::post('aml/alerts/{alert}/resolve', [AmlAlertController::class, 'resolve']);
    Route::post('aml/alerts/{alert}/escalate', [AmlAlertController::class, 'escalate']);

    // Fraud Cases Mapping
    Route::get('fraud/cases', [FraudCaseController::class, 'index']);
    Route::get('fraud/cases/{case}', [FraudCaseController::class, 'show']);
    Route::patch('fraud/cases/{case}/status', [FraudCaseController::class, 'updateStatus']);

});
