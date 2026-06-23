<?php

namespace App\Modules\Agent\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Agent\Http\Resources\AgentResource;
use App\Modules\Agent\Services\AgentService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * AgentAdminController — Admin sub-controller for agent management.
 *
 * Provides admin-scoped operations: listing, viewing, suspending, and activating agents.
 * Access is restricted to the `auth:admin` guard and enforced by the admin RBAC system.
 *
 * All routes are registered in Admin/Routes/api.php under the `agents.*` permission group.
 */
class AgentAdminController extends Controller
{
    use ApiResponse;

    /**
     * @param  AgentService  $agentService
     */
    public function __construct(
        protected AgentService $agentService
    ) {}

    /**
     * List all agents with optional search and status filters.
     *
     * Query parameters:
     *  - `search`  (string) partial phone number
     *  - `status`  (string) active|suspended|pending_kyc
     *  - `tier_id` (uuid)  filter by tier
     *  - `per_page` (int) default 20
     *
     * @param  Request  $request
     * @return JsonResponse
     */
    public function index(Request $request): JsonResponse
    {
        $this->authorize('agents.view');

        $agents = $this->agentService->search(
            $request->only(['search', 'status', 'tier_id']),
            (int) $request->input('per_page', 20)
        );

        return $this->success(AgentResource::collection($agents)->response()->getData(true));
    }

    /**
     * Get details of a specific agent.
     *
     * @param  Request  $request
     * @param  string   $agentId
     * @return JsonResponse
     */
    public function show(Request $request, string $agentId): JsonResponse
    {
        $this->authorize('agents.view');

        $agent = $this->agentService->getProfile($agentId);

        return $this->success(new AgentResource($agent));
    }

    /**
     * Suspend an agent — immediately prevents them from transacting.
     *
     * @param  Request  $request
     * @param  string   $agentId
     * @return JsonResponse
     */
    public function suspend(Request $request, string $agentId): JsonResponse
    {
        $this->authorize('agents.suspend');

        $agent = $this->agentService->suspend($agentId);

        return $this->success(new AgentResource($agent));
    }

    /**
     * Reactivate a previously suspended agent.
     *
     * @param  Request  $request
     * @param  string   $agentId
     * @return JsonResponse
     */
    public function activate(Request $request, string $agentId): JsonResponse
    {
        $this->authorize('agents.suspend');

        $agent = $this->agentService->activate($agentId);

        return $this->success(new AgentResource($agent));
    }
}
