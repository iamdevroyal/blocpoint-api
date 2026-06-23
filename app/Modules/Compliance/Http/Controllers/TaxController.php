<?php

namespace App\Modules\Compliance\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Compliance\Http\Requests\RemitTaxRequest;
use App\Modules\Compliance\Http\Requests\UpdateTaxSettingsRequest;
use App\Modules\Compliance\Http\Resources\FIRSSubmissionResource;
use App\Modules\Compliance\Http\Resources\TaxConfigurationResource;
use App\Modules\Compliance\Http\Resources\TaxRecordResource;
use App\Modules\Compliance\Http\Resources\TaxSummaryResource;
use App\Modules\Compliance\Repositories\TaxRepositoryInterface;
use App\Modules\Compliance\Services\FIRSIntegrationService;
use App\Modules\Compliance\Services\TaxComplianceService;
use App\Modules\Compliance\Services\TaxReportService;
use App\Modules\Compliance\Services\TaxTrackingService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Http\StreamedResponse;

/**
 * TaxController — Agent-facing endpoints for the Compliance (Tax) module.
 *
 * All routes require auth:sanctum middleware.
 * The authenticated agent's ID is always sourced from the JWT token.
 */
class TaxController extends Controller
{
    public function __construct(
        protected TaxReportService      $reportService,
        protected TaxTrackingService    $trackingService,
        protected FIRSIntegrationService $firsService,
        protected TaxComplianceService  $complianceService,
        protected TaxRepositoryInterface $taxRepository
    ) {}

    /**
     * GET /tax/dashboard
     * Return the agent's current tax dashboard metrics.
     *
     * @param  Request  $request
     * @return JsonResponse
     */
    public function dashboard(Request $request): JsonResponse
    {
        $agentId = $request->user()->id;
        $data    = $this->reportService->getTaxDashboard($agentId);

        return response()->json(['data' => $data]);
    }

    /**
     * GET /tax/records
     * Return paginated tax records for the authenticated agent.
     *
     * Optional query params: year, month
     *
     * @param  Request  $request
     * @return AnonymousResourceCollection
     */
    public function records(Request $request): AnonymousResourceCollection
    {
        $agentId = $request->user()->id;
        $year    = (int) $request->query('year', now()->year);
        $month   = $request->query('month') ? (int) $request->query('month') : null;

        $records = $this->trackingService->getRecordsForAgent($agentId, $year, $month);

        return TaxRecordResource::collection($records);
    }

    /**
     * GET /tax/summary/{period}
     * Return the aggregated tax summary for a given period.
     *
     * Period format: YYYY-MM (monthly) | YYYY-Q1 (quarterly) | YYYY (annual)
     *
     * @param  Request  $request
     * @param  string   $period
     * @return JsonResponse
     */
    public function summary(Request $request, string $period): JsonResponse
    {
        $agentId = $request->user()->id;

        [$periodType, $year, $month, $quarter] = $this->parsePeriod($period);

        $summary = $this->reportService->generateSummary($agentId, $periodType, $year, $month, $quarter);

        return response()->json(['data' => new TaxSummaryResource($summary)]);
    }

    /**
     * GET /tax/reports
     * Return all monthly summaries for the current year.
     *
     * @param  Request  $request
     * @return AnonymousResourceCollection
     */
    public function reports(Request $request): AnonymousResourceCollection
    {
        $agentId = $request->user()->id;
        $year    = (int) $request->query('year', now()->year);
        $summaries = $this->reportService->getYearSummaries($agentId, $year);

        return TaxSummaryResource::collection($summaries);
    }

    /**
     * POST /tax/remit
     * Submit a tax remittance to FIRS for a specific TaxSummary.
     *
     * @param  RemitTaxRequest  $request
     * @return JsonResponse
     */
    public function remit(RemitTaxRequest $request): JsonResponse
    {
        $agentId = $request->user()->id;

        $summary = $this->taxRepository->findSummary(
            agentId:    $agentId,
            periodType: $request->input('period_type', 'monthly'),
            year:       (int) $request->input('year', now()->year),
            month:      $request->input('month') ? (int) $request->input('month') : null,
            quarter:    $request->input('quarter') ? (int) $request->input('quarter') : null
        );

        if ($summary === null || $summary->id !== $request->tax_summary_id) {
            return response()->json(['message' => 'Tax summary not found for agent.'], 404);
        }

        $submission = $this->firsService->submitRemittance($summary, $request->tin);

        return response()->json(
            ['data' => new FIRSSubmissionResource($submission)],
            201
        );
    }

    /**
     * GET /tax/submissions
     * Return all FIRS submissions for the authenticated agent.
     *
     * @param  Request  $request
     * @return AnonymousResourceCollection
     */
    public function submissions(Request $request): AnonymousResourceCollection
    {
        $agentId     = $request->user()->id;
        $submissions = $this->complianceService->getSubmissions($agentId);

        return FIRSSubmissionResource::collection($submissions);
    }

    /**
     * GET /tax/settings — Retrieve the agent's tax configuration.
     *
     * @param  Request  $request
     * @return JsonResponse
     */
    public function getSettings(Request $request): JsonResponse
    {
        $config = $this->complianceService->getConfiguration($request->user()->id);

        return response()->json(['data' => new TaxConfigurationResource($config)]);
    }

    /**
     * PUT /tax/settings — Update the agent's tax configuration.
     *
     * @param  UpdateTaxSettingsRequest  $request
     * @return JsonResponse
     */
    public function updateSettings(UpdateTaxSettingsRequest $request): JsonResponse
    {
        $config = $this->complianceService->updateConfiguration(
            $request->user()->id,
            $request->validated()
        );

        return response()->json(['data' => new TaxConfigurationResource($config)]);
    }

    /**
     * GET /tax/submissions/{id}/receipt
     * Download a PDF tax receipt for a specific FIRS submission.
     *
     * Requires dompdf (barryvdh/laravel-dompdf). Falls back to JSON if not installed.
     *
     * @param  Request  $request
     * @param  string   $id  FIRSSubmission UUID
     * @return Response|JsonResponse
     */
    public function receipt(Request $request, string $id): Response|JsonResponse
    {
        $submission = $this->taxRepository->findSubmissionById($id);

        if ($submission === null || $submission->agent_id !== $request->user()->id) {
            return response()->json(['message' => 'Submission not found.'], 404);
        }

        if (!class_exists(\Barryvdh\DomPDF\Facade\Pdf::class)) {
            return response()->json([
                'data' => [
                    'message'        => 'PDF generation not available. Install barryvdh/laravel-dompdf.',
                    'submission_id'  => $submission->id,
                    'firs_reference' => $submission->firs_reference,
                    'tax_amount'     => $submission->tax_amount,
                ]
            ]);
        }

        $agent = $submission->agent;

        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('compliance.tax_receipt', [
            'submission' => $submission,
            'agent'      => $agent,
        ]);

        $filename = 'receipt_' . $submission->firs_reference . '_' . $submission->period_year . sprintf('%02d', $submission->period_month) . '.pdf';

        return response($pdf->output(), 200, [
            'Content-Type'        => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ]);
    }

    /**
     * GET /tax/reports/export
     * Stream a tax report download in the requested format (csv|pdf|excel).
     *
     * Query params:
     *   - format: csv (default) | pdf | excel
     *   - year:   integer (default: current year)
     *
     * @param  Request  $request
     * @return Response
     */
    public function export(Request $request): Response
    {
        $agentId = $request->user()->id;
        $year    = (int) $request->query('year', now()->year);
        $format  = strtolower((string) $request->query('format', 'csv'));

        if (!in_array($format, ['csv', 'pdf', 'excel'], true)) {
            $format = 'csv';
        }

        $result = $this->reportService->exportReports($agentId, $year, $format);

        return response($result['content'], 200, [
            'Content-Type'        => $result['mime'],
            'Content-Disposition' => 'attachment; filename="' . $result['filename'] . '"',
        ]);
    }

    /**
     * GET /tax/reports/custom
     * Aggregate tax records for a user-defined date range.
     *
     * Query params:
     *   - from: Date string (YYYY-MM-DD) — required
     *   - to:   Date string (YYYY-MM-DD) — required
     *
     * @param  Request  $request
     * @return JsonResponse
     */
    public function customReport(Request $request): JsonResponse
    {
        $request->validate([
            'from' => 'required|date|date_format:Y-m-d',
            'to'   => 'required|date|date_format:Y-m-d|after_or_equal:from',
        ]);

        $agentId = $request->user()->id;
        $from    = Carbon::parse($request->query('from'))->startOfDay();
        $to      = Carbon::parse($request->query('to'))->endOfDay();

        $data = $this->reportService->generateCustomRangeSummary($agentId, $from, $to);

        return response()->json(['data' => $data]);
    }

    /**
     * Parse a human-readable period string into its components.
     *
     * Supported formats:
     *   - "2026-01" → monthly
     *   - "2026-Q1" → quarterly
     *   - "2026"    → annual
     *
     * @param  string  $period
     * @return array{0: string, 1: int, 2: int|null, 3: int|null}
     */
    protected function parsePeriod(string $period): array
    {
        if (preg_match('/^(\d{4})-(\d{2})$/', $period, $m)) {
            return ['monthly', (int) $m[1], (int) $m[2], null];
        }
        if (preg_match('/^(\d{4})-Q([1-4])$/', $period, $m)) {
            return ['quarterly', (int) $m[1], null, (int) $m[2]];
        }
        return ['annual', (int) $period, null, null];
    }
}
