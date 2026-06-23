<?php

namespace App\Modules\Agent\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Agent\Http\Requests\SubmitKycRequest;
use App\Modules\Agent\Http\Resources\KycCaseResource;
use App\Modules\Agent\Http\Resources\TierResource;
use App\Modules\Agent\Services\KycService;
use App\Modules\Agent\Services\TierService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * KycController — Manages KYC tier upgrade submissions and status for agents.
 */
class KycController extends Controller
{
    use ApiResponse;

    /**
     * @param  KycService   $kycService
     * @param  TierService  $tierService
     */
    public function __construct(
        protected KycService  $kycService,
        protected TierService $tierService
    ) {}

    /**
     * Get all available tiers the agent can upgrade to.
     *
     * Returns all tiers regardless of the agent's current tier.
     * The frontend should use the agent's current tier to determine eligibility.
     *
     * @return JsonResponse
     */
    public function tiers(): JsonResponse
    {
        $tiers = $this->kycService->getAvailableTiers();

        return $this->success(TierResource::collection($tiers));
    }

    /**
     * Submit a new KYC case for tier upgrade.
     *
     * Validates that no pending case already exists for the target tier.
     * Files are stored to local/S3 storage; paths are never returned in the response.
     *
     * @param  SubmitKycRequest  $request
     * @return JsonResponse
     */
    public function submit(SubmitKycRequest $request): JsonResponse
    {
        $agent = $request->user();

        // Validate eligibility (must be one tier above current)
        $targetTierId = $request->input('target_tier_id');
        $targetTier   = \App\Modules\Agent\Models\Tier::findOrFail($targetTierId);

        if (!$this->tierService->isEligibleForUpgrade($agent->load('tier'), $targetTier)) {
            return $this->error('You are not eligible to upgrade to this tier.', 422);
        }

        $case = $this->kycService->submitCase(
            $agent,
            $targetTierId,
            $request->file('documents', [])
        );

        return $this->created(new KycCaseResource($case->load('targetTier', 'documents')));
    }

    /**
     * List all KYC cases submitted by the authenticated agent.
     *
     * @param  Request  $request
     * @return JsonResponse
     */
    public function cases(Request $request): JsonResponse
    {
        $cases = $this->kycService->getCasesForAgent($request->user()->id);

        return $this->success(KycCaseResource::collection($cases));
    }

    /**
     * Get the status and documents for a specific KYC case.
     *
     * Agents can only view their own cases — the route should be restricted
     * by the `auth:sanctum` middleware and policy authorization.
     *
     * @param  Request  $request
     * @param  string   $caseId
     * @return JsonResponse
     */
    public function status(Request $request, string $caseId): JsonResponse
    {
        $agent = $request->user();
        $case  = $this->kycService->getCase($caseId);

        // Ensure the case belongs to the authenticated agent
        abort_if($case->agent_id !== $agent->id, 403, 'Unauthorized.');

        return $this->success(new KycCaseResource($case));
    }
}
