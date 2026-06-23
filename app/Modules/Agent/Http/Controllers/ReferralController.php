<?php

namespace App\Modules\Agent\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Agent\Listeners\ReferralRewardListener;
use App\Modules\Agent\Repositories\AgentRepositoryInterface;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * ReferralController — Manages agent referral stats and code retrieval.
 *
 * All data access is delegated to AgentRepositoryInterface to maintain
 * the repository pattern and allow future service extraction.
 */
class ReferralController extends Controller
{
    use ApiResponse;

    /**
     * @param  AgentRepositoryInterface  $agentRepository
     */
    public function __construct(protected AgentRepositoryInterface $agentRepository) {}

    /**
     * Get the authenticated agent's referral stats.
     *
     * Returns:
     * - referral_code:    Their unique shareable code
     * - total_referrals:  Count of agents who used this code
     * - rewarded_count:   Count of referrals that triggered a payout
     * - pending_count:    Referrals awaiting first wallet funding
     * - total_earned:     Total NGN earned from referrals
     *
     * GET /api/v1/agents/referrals
     *
     * @param  Request  $request
     * @return JsonResponse
     */
    public function stats(Request $request): JsonResponse
    {
        $agent = $request->user();
        $stats = $this->agentRepository->getReferralStats($agent->id);

        return $this->success([
            'referral_code' => $agent->referral_code,
            ...$stats,
            'total_earned'  => $stats['rewarded_count'] * ReferralRewardListener::REWARD_AMOUNT,
        ]);
    }
}
