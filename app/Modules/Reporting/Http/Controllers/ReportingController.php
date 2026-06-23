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

class ReportingController extends Controller
{
    public function __construct(
        protected AnalyticsService $analyticsService,
        protected ReportService $reportService,
        protected ReportRepositoryInterface $reportRepo
    ) {}

    /**
     * Get high-level analytics dashboard for the agent.
     */
    public function analytics(AnalyticsRequest $request): JsonResponse
    {
        $agentId = $request->user()->id;
        $start = $request->input('start_date', now()->subDays(30)->toDateString());
        $end = $request->input('end_date', now()->toDateString());

        $data = $this->analyticsService->getAgentPerformance($agentId, $start, $end);

        return response()->json(['data' => $data]);
    }

    /**
     * List all reports requested by this agent.
     */
    public function index(AnalyticsRequest $request): AnonymousResourceCollection // reusing pagination params
    {
        $reports = $this->reportRepo->paginateByAgent($request->user()->id);
        
        return ReportResource::collection($reports);
    }

    /**
     * Request a new CSV report generation.
     */
    public function store(GenerateReportRequest $request): ReportResource
    {
        $report = $this->reportService->requestReport(
            $request->validated(),
            $request->user()->id,
            $request->input('type')
        );

        return new ReportResource($report);
    }

    /**
     * Download a completed report file.
     */
    public function download(string $id)
    {
        $report = $this->reportRepo->find($id);

        if (!$report || $report->agent_id !== auth()->id() || $report->status !== 'completed' || !$report->file_path) {
            return response()->json(['message' => 'Report not found or not ready.'], 404);
        }

        if (!Storage::disk('local')->exists($report->file_path)) {
            return response()->json(['message' => 'File not found on server.'], 404);
        }

        return Storage::disk('local')->download($report->file_path);
    }
}
