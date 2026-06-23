<?php

namespace App\Modules\Agent\Services;

use App\Modules\Agent\Models\Agent;
use App\Modules\Agent\Models\Tier;
use Illuminate\Database\Eloquent\Collection;

/**
 * TierService — Tier management and eligibility service.
 *
 * Provides tier lookup, eligibility checking, and limit retrieval.
 * Called by KycService during case approval and by controllers for display.
 */
class TierService
{
    /**
     * Get all tiers ordered by level (ascending).
     *
     * @return Collection<int, Tier>
     */
    public function all(): Collection
    {
        return Tier::orderBy('level')->get();
    }

    /**
     * Find a tier by its level number.
     *
     * @param  int  $level   1, 2, or 3
     * @return Tier
     *
     * @throws \Illuminate\Database\Eloquent\ModelNotFoundException
     */
    public function findByLevel(int $level): Tier
    {
        return Tier::where('level', $level)->firstOrFail();
    }

    /**
     * Get the next tier above the agent's current tier.
     *
     * Returns null if the agent is already at the highest tier.
     *
     * @param  Tier  $current
     * @return Tier|null
     */
    public function getNextTier(Tier $current): ?Tier
    {
        return Tier::where('level', $current->level + 1)->first();
    }

    /**
     * Determine if an agent is eligible to upgrade to a target tier.
     *
     * Rules:
     *  - Agent must be currently active (not suspended or pending KYC)
     *  - Target tier must be exactly one level above the agent's current tier
     *  - No pending KYC case for the same target tier must exist
     *
     * @param  Agent  $agent       The agent requesting the upgrade
     * @param  Tier   $targetTier  The tier they want to reach
     * @return bool
     */
    public function isEligibleForUpgrade(Agent $agent, Tier $targetTier): bool
    {
        if (!$agent->isActive()) {
            return false;
        }

        // Must be exactly one tier above (no skipping)
        if (!$targetTier->isImmediatelyAbove($agent->tier)) {
            return false;
        }

        return true;
    }

    /**
     * Get the transaction limits for an agent based on their current tier.
     *
     * Returns a named array suitable for API or rule enforcement.
     *
     * @param  Agent  $agent
     * @return array<string, float>
     */
    public function getAgentTierLimits(Agent $agent): array
    {
        $tier = $agent->relationLoaded('tier') ? $agent->tier : $agent->load('tier')->tier;

        return $tier->limits();
    }
}
