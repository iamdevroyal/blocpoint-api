<?php

namespace App\Modules\Compliance\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Compliance\Http\Resources\FIRSSubmissionResource;
use App\Modules\Compliance\Http\Resources\TaxSummaryResource;
use App\Modules\Compliance\Models\FIRSSubmission;
use App\Modules\Compliance\Repositories\TaxRepositoryInterface;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;


/**
 * TaxAdminController — Admin-facing endpoints for the Compliance module.
 *
 * Allows back-office admins to review agent compliance summaries and
 * track FIRS submission history across the entire platform.
 * All routes require auth:admin middleware with 'compliance.view' permission.
 */
class TaxAdminController extends Controller
{
    public function __construct(
        protected TaxRepositoryInterface $taxRepository
    ) {
    }
    /**
     * GET /admin/compliance/summaries
     * List all agents' tax summaries, filterable by payment status and year.
     *
     * @param  Request  $request
     * @return AnonymousResourceCollection
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        if (!$request->user()->hasPermission('compliance.view')) {
            abort(403, 'Insufficient permissions.');
        }


        $year   = (int) $request->query('year', now()->year);
        $status = $request->query('payment_status');

        $summaries = $this->taxRepository->getSummariesForYear(null, $year);

        if (!empty($status)) {
            $summaries = $summaries->filter(fn ($s) => $s->payment_status === $status);
        }

        return TaxSummaryResource::collection($summaries);
    }

    /**
     * GET /admin/compliance/summaries/{agentId}
     * Drill down into a specific agent's tax summaries.
     *
     * @param  Request  $request
     * @param  string   $agentId
     * @return JsonResponse
     */
    public function agentSummary(Request $request, string $agentId): JsonResponse
    {
        if (!$request->user()->hasPermission('compliance.view')) {
            abort(403, 'Insufficient permissions.');
        }


        $year      = (int) $request->query('year', now()->year);
        $summaries = $this->taxRepository->getSummariesForYear($agentId, $year);

        return response()->json(['data' => TaxSummaryResource::collection($summaries)]);
    }

    /**
     * GET /admin/compliance/submissions
     * List all FIRS submissions platform-wide, filterable by status.
     *
     * @param  Request  $request
     * @return AnonymousResourceCollection
     */
    public function submissions(Request $request): AnonymousResourceCollection
    {
        if (!$request->user()->hasPermission('compliance.view')) {
            abort(403, 'Insufficient permissions.');
        }


        $status  = $request->query('status');
        $agentId = $request->query('agent_id');
        $from    = $request->query('from');
        $to      = $request->query('to');

        $query = \App\Modules\Compliance\Models\FIRSSubmission::with(['agent', 'summary']);

        if (!empty($status)) {
            $query->where('status', $status);
        }

        if (!empty($agentId)) {
            $query->forAgent($agentId);
        }

        if (!empty($from)) {
            $query->where('submitted_at', '>=', Carbon::parse($from)->startOfDay());
        }

        if (!empty($to)) {
            $query->where('submitted_at', '<=', Carbon::parse($to)->endOfDay());
        }

        $submissions = $query->latest('submitted_at')->paginate(20);

        return FIRSSubmissionResource::collection($submissions);
    }

    /**
     * GET /admin/compliance/submissions/{id}
     * Detailed view of a single FIRS submission including raw webhook payload.
     *
     * @param  Request  $request
     * @param  string   $id
     * @return JsonResponse
     */
    public function showSubmission(Request $request, string $id): JsonResponse

    {
        if (!$request->user()->hasPermission('compliance.view')) {
            abort(403, 'Insufficient permissions.');
        }


        $submission = $this->taxRepository->findSubmissionById($id);

        if ($submission === null) {
            return response()->json(['message' => 'Submission not found.'], 404);
        }

        return response()->json([
            'data' => [
                'submission'      => new FIRSSubmissionResource($submission),
                'request_payload' => $submission->request_payload,
                'response_payload'=> $submission->response_payload,
            ],
        ]);
    }

    /**
     * GET /admin/compliance/webhook-logs
     * Lightweight view focused on webhook callbacks (response payloads).
     *
     * @param  Request  $request
     * @return JsonResponse
     */
    public function webhookLogs(Request $request): JsonResponse
    {
        if (!$request->user()->hasPermission('compliance.view')) {
            abort(403, 'Insufficient permissions.');
        }


        $status  = $request->query('status');
        $agentId = $request->query('agent_id');
        $from    = $request->query('from');
        $to      = $request->query('to');

        $query = FIRSSubmission::query()
            ->whereNotNull('response_payload')
            ->with(['agent', 'summary']);

        if (!empty($status)) {
            $query->where('status', $status);
        }

        if (!empty($agentId)) {
            $query->forAgent($agentId);
        }

        if (!empty($from)) {
            $query->where('updated_at', '>=', Carbon::parse($from)->startOfDay());
        }

        if (!empty($to)) {
            $query->where('updated_at', '<=', Carbon::parse($to)->endOfDay());
        }

        $perPage = (int) $request->query('per_page', 25);

        $logs = $query->orderByDesc('updated_at')->paginate($perPage);

        return response()->json([
            'data' => $logs->map(function (FIRSSubmission $submission) {
                return [
                    'id'              => $submission->id,
                    'agent_id'        => $submission->agent_id,
                    'status'          => $submission->status,
                    'firs_reference'  => $submission->firs_reference,
                    'updated_at'      => $submission->updated_at?->toIso8601String(),
                    'response_payload'=> $submission->response_payload,
                ];
            }),
            'meta' => [
                'current_page' => $logs->currentPage(),
                'last_page'    => $logs->lastPage(),
                'per_page'     => $logs->perPage(),
                'total'        => $logs->total(),
            ],
        ]);
    }
}
