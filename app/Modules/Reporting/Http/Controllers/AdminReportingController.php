<?php

namespace App\Modules\Reporting\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Reporting\Http\Requests\AnalyticsRequest;
use App\Modules\Reporting\Http\Requests\GenerateReportRequest;
use App\Modules\Reporting\Http\Resources\ReportResource;
use App\Modules\Reporting\Repositories\ReportRepositoryInterface;
use App\Modules\Reporting\Services\AnalyticsService;
use App\Modules\Reporting\Services\ReportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AdminReportingController extends Controller
{
    public function __construct(
        protected AnalyticsService $analyticsService,
        protected ReportService $reportService,
        protected ReportRepositoryInterface $reportRepo
    ) {}

    /**
     * Get high-level analytics dashboard for ALL system data.
     */
    public function analytics(AnalyticsRequest $request): JsonResponse
    {
        $start = $request->input('start_date', now()->subDays(30)->toDateString());
        $end = $request->input('end_date', now()->toDateString());

        $data = $this->analyticsService->getSystemAnalytics($start, $end);

        return response()->json(['data' => $data]);
    }

    /**
     * List all system level reports (agent_id = null).
     */
    public function index(AnalyticsRequest $request): AnonymousResourceCollection
    {
        $reports = $this->reportRepo->paginateByAgent(null);
        
        return ReportResource::collection($reports);
    }

    /**
     * Request a new overall system CSV report generation.
     */
    public function store(GenerateReportRequest $request): ReportResource
    {
        $report = $this->reportService->requestReport(
            $request->validated(),
            null, // System level report
            $request->input('type')
        );

        return new ReportResource($report);
    }

    /**
     * Download a completed system report file.
     */
    public function download(string $id)
    {
        $report = $this->reportRepo->find($id);

        if (!$report || $report->status !== 'completed' || !$report->file_path) {
            return response()->json(['message' => 'Report not found or not ready.'], 404);
        }

        if (!Storage::disk('local')->exists($report->file_path)) {
            return response()->json(['message' => 'File not found on server.'], 404);
        }

        return Storage::disk('local')->download($report->file_path);
    }
}
