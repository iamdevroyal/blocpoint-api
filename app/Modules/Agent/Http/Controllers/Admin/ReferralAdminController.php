<?php

namespace App\Modules\Agent\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Agent\Listeners\ReferralRewardListener;
use App\Modules\Agent\Repositories\AgentRepositoryInterface;
use App\Modules\Agent\Http\Resources\AgentResource;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * ReferralAdminController — Admin oversight for the referral programme.
 *
 * Provides admin-scoped read-only and management views of referral activity.
 * Access is restricted to the `auth:admin` guard via the Agent module api.php.
 *
 * All data access is delegated to AgentRepositoryInterface to maintain
 * the repository pattern and allow future service extraction.
 */
class ReferralAdminController extends Controller
{
    use ApiResponse;

    /**
     * @param  AgentRepositoryInterface  $agentRepository
     */
    public function __construct(protected AgentRepositoryInterface $agentRepository) {}

    /**
     * List all agents who were referred by someone, paginated.
     *
     * Query parameters:
     *  - `per_page` (int)    default 20
     *  - `rewarded` (bool)   filter by whether the referral was rewarded
     *
     * GET /api/v1/admin/referrals
     *
     * @param  Request  $request
     * @return JsonResponse
     */
    public function index(Request $request): JsonResponse
    {
        $this->authorize('agents.view');

        $perPage  = (int) $request->input('per_page', 20);
        $rewarded = $request->input('rewarded');

        $query = \App\Modules\Agent\Models\Agent::on('core')
            ->with(['profile', 'referrer.profile'])
            ->whereNotNull('referred_by_id')
            ->when($rewarded !== null, fn ($q) =>
                $rewarded
                    ? $q->whereNotNull('referral_rewarded_at')
                    : $q->whereNull('referral_rewarded_at')
            )
            ->latest();

        $agents = $query->paginate($perPage);

        return $this->success([
            'data' => $agents->getCollection()->map(fn ($agent) => [
                'agent'              => new AgentResource($agent),
                'referred_by'        => $agent->referrer ? new AgentResource($agent->referrer) : null,
                'rewarded_at'        => $agent->referral_rewarded_at?->toIso8601String(),
                'reward_amount'      => $agent->referral_rewarded_at ? ReferralRewardListener::REWARD_AMOUNT : null,
            ]),
            'meta' => [
                'current_page' => $agents->currentPage(),
                'per_page'     => $agents->perPage(),
                'total'        => $agents->total(),
                'last_page'    => $agents->lastPage(),
            ],
        ]);
    }

    /**
     * Get a referral programme summary for a specific agent (how many they referred, earnings).
     *
     * GET /api/v1/admin/referrals/{agentId}/stats
     *
     * @param  Request  $request
     * @param  string   $agentId
     * @return JsonResponse
     */
    public function agentStats(Request $request, string $agentId): JsonResponse
    {
        $this->authorize('agents.view');

        $agent = $this->agentRepository->findOrFail($agentId);
        $stats = $this->agentRepository->getReferralStats($agentId);

        return $this->success([
            'agent'         => new AgentResource($agent->load('profile')),
            'referral_code' => $agent->referral_code,
            ...$stats,
            'total_earned'  => $stats['rewarded_count'] * ReferralRewardListener::REWARD_AMOUNT,
        ]);
    }

    /**
     * Manually void a referral reward (e.g. fraud reversal).
     * Clears referral_rewarded_at so the reward can be recalculated if needed.
     *
     * POST /api/v1/admin/referrals/{agentId}/void-reward
     *
     * @param  Request  $request
     * @param  string   $agentId
     * @return JsonResponse
     */
    public function voidReward(Request $request, string $agentId): JsonResponse
    {
        $this->authorize('agents.suspend');

        $agent = $this->agentRepository->findOrFail($agentId);

        $agent->update(['referral_rewarded_at' => null]);

        return $this->success([
            'message'  => 'Referral reward voided successfully.',
            'agent_id' => $agentId,
        ]);
    }
}
