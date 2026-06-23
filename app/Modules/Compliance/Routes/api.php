<?php

use App\Modules\Compliance\Http\Controllers\Admin\AdminTaxConfigurationController;
use App\Modules\Compliance\Http\Controllers\Admin\AdminTaxRecordController;
use App\Modules\Compliance\Http\Controllers\Admin\TaxAdminController;
use App\Modules\Compliance\Http\Controllers\FirsWebhookController;
use App\Modules\Compliance\Http\Controllers\TaxController;
use App\Modules\Compliance\Http\Controllers\TaxEvaluationController;
use Illuminate\Support\Facades\Route;


/*
|--------------------------------------------------------------------------
| Compliance Module Routes
|--------------------------------------------------------------------------
|
| Agent-facing endpoints require auth:sanctum middleware.
| Admin-facing endpoints require auth:admin middleware.
| All routes are prefixed with /api/v1 by the bootstrap loader.
|
*/

// ─── Agent-Facing Tax Routes ──────────────────────────────────────────────────
Route::middleware(['auth:sanctum', 'throttle:60,1'])->prefix('tax')->group(function () {

    // Dashboard metrics
    Route::get('dashboard', [TaxController::class, 'dashboard']);

    // Paginated tax records
    Route::get('records', [TaxController::class, 'records']);

    // Period summary (format: YYYY-MM, YYYY-Q1, or YYYY)
    Route::get('summary/{period}', [TaxController::class, 'summary']);

    // All summaries for a year (reports view)
    Route::get('reports', [TaxController::class, 'reports']);

    // FIRS remittance (throttled — 10/min to prevent abuse)
    Route::middleware('throttle:10,1')->post('remit', [TaxController::class, 'remit']);

    // FIRS submission history
    Route::get('submissions', [TaxController::class, 'submissions']);

    // Tax settings (GET = fetch, PUT = update)
    Route::get('settings', [TaxController::class, 'getSettings']);
    Route::put('settings', [TaxController::class, 'updateSettings']);

    // PDF tax receipt for a specific FIRS submission
    Route::get('submissions/{id}/receipt', [TaxController::class, 'receipt']);

    // Export annual report (format: csv|pdf|excel), year param optional
    Route::get('reports/export', [TaxController::class, 'export']);

    // Custom date range report
    Route::get('reports/custom', [TaxController::class, 'customReport']);

    // Tax evaluation (used by Transaction module before committing)
    Route::post('evaluate', [TaxEvaluationController::class, 'evaluate']);
    Route::post('reserve', [TaxEvaluationController::class, 'reserve']);
});



// ─── Admin-Facing Compliance Routes ──────────────────────────────────────────
Route::middleware(['auth:admin', 'throttle:60,1'])->prefix('admin/compliance')->group(function () {

    // All agents' summaries (filterable by year and payment_status)
    Route::get('summaries', [TaxAdminController::class, 'index']);

    // Drilldown for a specific agent
    Route::get('summaries/{agentId}', [TaxAdminController::class, 'agentSummary']);

    // All FIRS submissions platform-wide
    Route::get('submissions', [TaxAdminController::class, 'submissions']);

    // Single submission detail (including webhook payloads)
    Route::get('submissions/{id}', [TaxAdminController::class, 'showSubmission']);

    // FIRS webhook logs (lightweight view over submissions with response payload)
    Route::get('webhook-logs', [TaxAdminController::class, 'webhookLogs']);

    // TaxConfiguration CRUD
    Route::get('tax-configurations', [AdminTaxConfigurationController::class, 'index']);
    Route::get('tax-configurations/{id}', [AdminTaxConfigurationController::class, 'show']);
    Route::post('tax-configurations', [AdminTaxConfigurationController::class, 'store']);
    Route::put('tax-configurations/{id}', [AdminTaxConfigurationController::class, 'update']);
    Route::delete('tax-configurations/{id}', [AdminTaxConfigurationController::class, 'destroy']);

    // TaxRecord listing and drill-down
    Route::get('tax-records', [AdminTaxRecordController::class, 'index']);
    Route::get('tax-records/{id}', [AdminTaxRecordController::class, 'show']);

    // TaxEvent ledger (VAT, EMTL, digital_gain events)
    Route::get('tax-events', [\App\Modules\Compliance\Http\Controllers\Admin\AdminTaxEventController::class, 'index']);
    Route::get('tax-events/totals', [\App\Modules\Compliance\Http\Controllers\Admin\AdminTaxEventController::class, 'totals']);
    Route::get('tax-events/export', [\App\Modules\Compliance\Http\Controllers\Admin\AdminTaxEventController::class, 'export']);
    Route::get('tax-events/{id}', [\App\Modules\Compliance\Http\Controllers\Admin\AdminTaxEventController::class, 'show']);
});


// ─── FIRS Webhook Endpoint ───────────────────────────────────────────────────
// No auth middleware — secured via IP allowlisting + HMAC verification.
Route::post('webhooks/firs', [FirsWebhookController::class, 'handle'])
    ->middleware('throttle:60,1');
