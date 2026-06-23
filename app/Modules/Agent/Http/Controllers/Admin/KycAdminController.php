<?php

namespace App\Modules\Agent\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Agent\Http\Resources\KycCaseResource;
use App\Modules\Agent\Models\KycCase;
use App\Modules\Agent\Services\KycService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * KycAdminController — Admin sub-controller for KYC case review.
 *
 * Lists pending cases and allows admin reviewers to approve or reject them.
 * Restricted to the `auth:admin` guard; requires `kyc.approve` or `kyc.view` permission.
 *
 * All routes are registered in Admin/Routes/api.php.
 */
class KycAdminController extends Controller
{
    use ApiResponse;

    /**
     * @param  KycService  $kycService
     */
    public function __construct(
        protected KycService $kycService
    ) {}

    /**
     * List KYC cases with optional status filter.
     *
     * Query parameters:
     *  - `status`  (string) pending|approved|rejected (default: pending)
     *
     * @param  Request  $request
     * @return JsonResponse
     */
    public function index(Request $request): JsonResponse
    {
        $this->authorize('kyc.view');

        $status = $request->input('status', 'pending');

        $cases = KycCase::where('status', $status)
            ->with(['agent.profile', 'targetTier', 'documents'])
            ->latest('submitted_at')
            ->paginate($request->input('per_page', 20));

        return $this->success(KycCaseResource::collection($cases)->response()->getData(true));
    }

    /**
     * Get the details of a single KYC case for review.
     *
     * @param  Request  $request
     * @param  string   $caseId
     * @return JsonResponse
     */
    public function show(Request $request, string $caseId): JsonResponse
    {
        $this->authorize('kyc.view');

        $case = $this->kycService->getCase($caseId);

        return $this->success(new KycCaseResource($case));
    }

    /**
     * Approve a KYC case and upgrade the agent's tier.
     *
     * @param  Request  $request
     * @param  string   $caseId
     * @return JsonResponse
     */
    public function approve(Request $request, string $caseId): JsonResponse
    {
        $this->authorize('kyc.approve');

        $case   = $this->kycService->getCase($caseId);
        $result = $this->kycService->approve($case, $request->user()->id);

        return $this->success(new KycCaseResource($result));
    }

    /**
     * Reject a KYC case with a reason.
     *
     * @param  Request  $request
     * @param  string   $caseId
     * @return JsonResponse
     */
    public function reject(Request $request, string $caseId): JsonResponse
    {
        $this->authorize('kyc.approve');

        $request->validate([
            'reason' => 'required|string|min:10|max:500',
        ]);

        $case   = $this->kycService->getCase($caseId);
        $result = $this->kycService->reject($case, $request->user()->id, $request->input('reason'));

        return $this->success(new KycCaseResource($result));
    }
}
