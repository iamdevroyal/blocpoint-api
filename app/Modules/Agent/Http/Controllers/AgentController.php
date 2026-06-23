<?php

namespace App\Modules\Agent\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Agent\Http\Requests\UpdateProfileRequest;
use App\Modules\Agent\Http\Resources\AgentResource;
use App\Modules\Agent\Http\Resources\TierResource;
use App\Modules\Agent\Services\AgentService;
use App\Modules\Agent\Services\TierService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * AgentController — Manages the authenticated agent's profile and tier information.
 */
class AgentController extends Controller
{
    use ApiResponse;

    /**
     * @param  AgentService  $agentService
     * @param  TierService   $tierService
     */
    public function __construct(
        protected AgentService $agentService,
        protected TierService  $tierService
    ) {}

    /**
     * Get the current authenticated agent's full profile.
     *
     * Returns agent data with loaded tier and profile relations.
     *
     * @param  Request  $request
     * @return JsonResponse
     */
    public function me(Request $request): JsonResponse
    {
        $agent = $this->agentService->getProfile($request->user()->id);

        return $this->success(new AgentResource($agent));
    }

    /**
     * Update the agent's profile PII (personally identifiable information).
     *
     * All fields are optional — only provided fields are updated.
     * BVN and NIN are NOT updateable here (requires separate KYC flow).
     *
     * @param  UpdateProfileRequest  $request
     * @return JsonResponse
     */
    public function updateProfile(UpdateProfileRequest $request): JsonResponse
    {
        $agent = $this->agentService->updateProfile(
            $request->user()->id,
            $request->validated()
        );

        return $this->success(new AgentResource($agent));
    }

    /**
     * Get the current agent's tier with transaction limits.
     *
     * @param  Request  $request
     * @return JsonResponse
     */
    public function tier(Request $request): JsonResponse
    {
        $agent = $request->user()->load('tier');

        return $this->success(new TierResource($agent->tier));
    }
}
