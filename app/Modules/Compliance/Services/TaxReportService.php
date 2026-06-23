<?php

namespace App\Modules\Compliance\Services;

use App\Modules\Compliance\Events\TaxReportGenerated;
use App\Modules\Compliance\Models\TaxRecord;
use App\Modules\Compliance\Models\TaxSummary;
use App\Modules\Compliance\Repositories\TaxRepositoryInterface;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

/**
 * TaxReportService — Aggregates TaxRecords into period-based TaxSummaries.
 *
 * Called by UpdateTaxSummaryListener after each IncomeRecorded event,
 * and by TaxController for on-demand reporting.
 * Uses the repository pattern for all data access.
 */
class TaxReportService
{
    /**
     * @param  TaxRepositoryInterface  $repository
     */
    public function __construct(
        protected TaxRepositoryInterface $repository
    ) {}

    /**
     * Generate (or refresh) a tax summary for a given agent and period.
     *
     * Uses the repository's upsertSummary() so it is safe to call multiple times —
     * each call refreshes the aggregated totals from source TaxRecords.
     *
     * @param  string    $agentId
     * @param  string    $periodType  monthly|quarterly|annual
     * @param  int       $year
     * @param  int|null  $month
     * @param  int|null  $quarter
     * @return TaxSummary
     */
    public function generateSummary(
        string $agentId,
        string $periodType,
        int    $year,
        ?int   $month   = null,
        ?int   $quarter = null
    ): TaxSummary {
        $aggregated = $this->repository->aggregatePeriod($agentId, $year, $month, $quarter);

        $summary = $this->repository->upsertSummary([
            'agent_id'       => $agentId,
            'period_type'    => $periodType,
            'period_year'    => $year,
            'period_month'   => $month,
            'period_quarter' => $quarter,
            'total_income'   => $aggregated['total_income'],
            'total_tax'      => $aggregated['total_tax'],
            'income_by_type' => $aggregated['income_by_type'],
            'tax_by_type'    => $aggregated['tax_by_type'],
            'payment_status' => $aggregated['total_tax'] > 0 ? 'pending' : 'paid',
        ]);

        event(new TaxReportGenerated($summary));

        return $summary;
    }

    /**
     * Retrieve an existing summary for a given period without regenerating it.
     *
     * @param  string    $agentId
     * @param  string    $periodType
     * @param  int       $year
     * @param  int|null  $month
     * @param  int|null  $quarter
     * @return TaxSummary|null
     */
    public function getSummaryForPeriod(
        string $agentId,
        string $periodType,
        int    $year,
        ?int   $month   = null,
        ?int   $quarter = null
    ): ?TaxSummary {
        return $this->repository->findSummary($agentId, $periodType, $year, $month, $quarter);
    }

    /**
     * Build the dashboard metrics for a given agent.
     *
     * Returns:
     *  - current_month_tax:     tax owed for the current calendar month
     *  - current_month_income:  income for the current calendar month
     *  - ytd_tax:               year-to-date tax owed
     *  - ytd_income:            year-to-date gross income
     *  - next_filing_date:      first day of next month (for monthly filers)
     *  - compliance_status:     compliant|overdue
     *
     * @param  string  $agentId
     * @return array<string, mixed>
     */
    public function getTaxDashboard(string $agentId): array
    {
        $now   = now();
        $year  = $now->year;
        $month = $now->month;

        // Use repository for current month aggregation and YTD
        $monthData = $this->repository->aggregatePeriod($agentId, $year, $month, null);
        $ytdData   = $this->repository->aggregatePeriod($agentId, $year, null, null);

        $hasOverdue = TaxSummary::forAgent($agentId)
            ->withStatus('overdue')
            ->where('period_year', $year)
            ->exists();

        return [
            'current_month_tax'    => round($monthData['total_tax'], 2),
            'current_month_income' => round($monthData['total_income'], 2),
            'ytd_tax'              => round($ytdData['total_tax'], 2),
            'ytd_income'           => round($ytdData['total_income'], 2),
            'next_filing_date'     => $now->copy()->addMonthNoOverflow()->startOfMonth()->toDateString(),
            'compliance_status'    => $hasOverdue ? 'overdue' : 'compliant',
        ];
    }

    /**
     * Generate a tax summary for a custom date range.
     *
     * Aggregates TaxRecords between the given dates (inclusive).
     * Returns raw aggregated data — does NOT persist a TaxSummary row
     * since custom ranges don't necessarily align with standard periods.
     *
     * @param  string  $agentId
     * @param  Carbon  $from    Start date (inclusive)
     * @param  Carbon  $to      End date   (inclusive)
     * @return array<string, mixed>
     */
    public function generateCustomRangeSummary(string $agentId, Carbon $from, Carbon $to): array
    {
        $records = TaxRecord::forAgent($agentId)
            ->where('period_year',  '>=', $from->year)
            ->where('period_year',  '<=', $to->year)
            ->where(function ($q) use ($from, $to) {
                // Month-level filtering within the year boundaries
                $q->where(function ($q2) use ($from) {
                    $q2->where('period_year', $from->year)
                       ->where('period_month', '>=', $from->month);
                })->orWhere(function ($q2) use ($to) {
                    $q2->where('period_year', $to->year)
                       ->where('period_month', '<=', $to->month);
                })->orWhereBetween('period_year', [$from->year + 1, $to->year - 1]);
            })
            ->get();

        $incomeByType = [];
        $taxByType    = [];

        foreach ($records as $record) {
            $type = $record->income_type;
            $incomeByType[$type] = ($incomeByType[$type] ?? 0.0) + (float) $record->income_amount;
            $taxByType[$type]    = ($taxByType[$type]    ?? 0.0) + (float) $record->tax_amount;
        }

        return [
            'from'           => $from->toDateString(),
            'to'             => $to->toDateString(),
            'total_income'   => round(array_sum($incomeByType), 2),
            'total_tax'      => round(array_sum($taxByType), 2),
            'total_records'  => $records->count(),
            'income_by_type' => $incomeByType,
            'tax_by_type'    => $taxByType,
        ];
    }

    /**
     * Export tax reports for a given agent and year in the requested format.
     *
     * Supported formats: 'csv' (always available), 'pdf' (requires dompdf),
     * 'excel' (requires maatwebsite/excel).
     * Falls back to CSV gracefully if PDF/Excel packages aren't installed.
     *
     * @param  string  $agentId
     * @param  int     $year
     * @param  string  $format  'csv' | 'pdf' | 'excel'
     * @return array{content: string, filename: string, mime: string}
     */
    public function exportReports(string $agentId, int $year, string $format = 'csv'): array
    {
        $summaries = $this->repository->getSummariesForYear($agentId, $year);

        return match ($format) {
            'pdf'   => $this->exportAsPdf($agentId, $year, $summaries),
            'excel' => $this->exportAsExcel($agentId, $year, $summaries),
            default => $this->exportAsCsv($agentId, $year, $summaries),
        };
    }

    /**
     * Export summaries as a CSV file.
     *
     * @param  string      $agentId
     * @param  int         $year
     * @param  Collection  $summaries
     * @return array{content: string, filename: string, mime: string}
     */
    protected function exportAsCsv(string $agentId, int $year, Collection $summaries): array
    {
        $rows = [['Period', 'Type', 'Total Income (NGN)', 'Total Tax (NGN)', 'Status']];

        foreach ($summaries as $s) {
            $period = $s->period_type === 'monthly'
                ? sprintf('%04d-%02d', $s->period_year, $s->period_month)
                : sprintf('%04d-Q%d', $s->period_year, $s->period_quarter ?? 1);

            $rows[] = [
                $period,
                $s->period_type,
                number_format((float) $s->total_income, 2),
                number_format((float) $s->total_tax, 2),
                $s->payment_status,
            ];
        }

        $csv = '';
        foreach ($rows as $row) {
            $csv .= implode(',', array_map(fn ($v) => '"' . str_replace('"', '""', $v) . '"', $row)) . "\n";
        }

        return [
            'content'  => $csv,
            'filename' => "tax_report_{$agentId}_{$year}.csv",
            'mime'     => 'text/csv',
        ];
    }

    /**
     * Export summaries as a PDF file using barryvdh/laravel-dompdf.
     *
     * Falls back to CSV if dompdf is not installed.
     *
     * @param  string      $agentId
     * @param  int         $year
     * @param  Collection  $summaries
     * @return array{content: string, filename: string, mime: string}
     */
    protected function exportAsPdf(string $agentId, int $year, Collection $summaries): array
    {
        if (!class_exists(\Barryvdh\DomPDF\Facade\Pdf::class)) {
            return $this->exportAsCsv($agentId, $year, $summaries);
        }

        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('compliance.tax_report', [
            'summaries' => $summaries,
            'year'      => $year,
            'agentId'   => $agentId,
        ]);

        return [
            'content'  => $pdf->output(),
            'filename' => "tax_report_{$agentId}_{$year}.pdf",
            'mime'     => 'application/pdf',
        ];
    }

    /**
     * Export summaries as an Excel file using maatwebsite/excel.
     *
     * Falls back to CSV if the package is not installed.
     *
     * @param  string      $agentId
     * @param  int         $year
     * @param  Collection  $summaries
     * @return array{content: string, filename: string, mime: string}
     */
    protected function exportAsExcel(string $agentId, int $year, Collection $summaries): array
    {
        if (!class_exists(\Maatwebsite\Excel\Facades\Excel::class)) {
            return $this->exportAsCsv($agentId, $year, $summaries);
        }

        // Build rows array for the Excel export
        $rows = [['Period', 'Type', 'Total Income (NGN)', 'Total Tax (NGN)', 'Status']];
        foreach ($summaries as $s) {
            $period = $s->period_type === 'monthly'
                ? sprintf('%04d-%02d', $s->period_year, $s->period_month)
                : sprintf('%04d-Q%d', $s->period_year, $s->period_quarter ?? 1);
            $rows[] = [$period, $s->period_type, (float) $s->total_income, (float) $s->total_tax, $s->payment_status];
        }

        $filename = "tax_report_{$agentId}_{$year}.xlsx";

        \Maatwebsite\Excel\Facades\Excel::store(
            new \App\Modules\Compliance\Exports\TaxReportExport($rows),
            $filename,
            'local'
        );

        return [
            'content'  => \Illuminate\Support\Facades\Storage::get($filename),
            'filename' => $filename,
            'mime'     => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ];
    }

    /**
     * Get all period summaries for a given agent in a specific year.
     *
     * @param  string  $agentId
     * @param  int     $year
     * @return Collection<int, TaxSummary>
     */
    public function getYearSummaries(string $agentId, int $year): Collection
    {
        return $this->repository->getSummariesForYear($agentId, $year);
    }
}
