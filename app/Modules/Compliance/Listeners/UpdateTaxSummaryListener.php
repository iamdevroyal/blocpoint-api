<?php

namespace App\Modules\Compliance\Listeners;

use App\Modules\Compliance\Events\IncomeRecorded;
use App\Modules\Compliance\Services\TaxReportService;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * UpdateTaxSummaryListener — Re-aggregates the monthly TaxSummary whenever income is recorded.
 *
 * Queued to avoid blocking the transaction flow. Calls TaxReportService::generateSummary()
 * which uses updateOrCreate — safe to run multiple times for the same period.
 */
class UpdateTaxSummaryListener implements ShouldQueue
{
    /**
     * @param  TaxReportService  $reportService
     */
    public function __construct(
        protected TaxReportService $reportService
    ) {}

    /**
     * Handle the IncomeRecorded event.
     *
     * @param  IncomeRecorded  $event
     * @return void
     */
    public function handle(IncomeRecorded $event): void
    {
        $record = $event->record;

        $this->reportService->generateSummary(
            agentId:    $record->agent_id,
            periodType: 'monthly',
            year:       $record->period_year,
            month:      $record->period_month,
        );
    }
}
