<?php

namespace App\Modules\Lending\Services;

use App\Modules\Agent\Models\Agent;

class CreditScoringService
{
    /**
     * Define maximum allowable loan amounts by tier.
     * Tier 1: Ineligible (0)
     * Tier 2: Up to 50k
     * Tier 3: Up to 500k
     */
    protected const TIER_LIMITS = [
        1 => 0,
        2 => 50000.00,
        3 => 500000.00,
    ];

    /**
     * Evaluate an agent's eligibility for a loan.
     * 
     * @param Agent $agent
     * @return array Contains 'is_eligible' (bool) and 'max_amount' (float)
     */
    public function evaluate(Agent $agent): array
    {
        $tierLevel = $agent->tier->level ?? 1;

        // Tier 1 is strictly ineligible per PRD requirements
        if ($tierLevel < 2) {
            return [
                'is_eligible' => false,
                'max_amount'  => 0.00,
                'reason'      => 'Requires Tier 2 or higher to access Micro-Lending.',
            ];
        }

        // Check if agent is suspended
        if ($agent->status === 'suspended') {
            return [
                'is_eligible' => false,
                'max_amount'  => 0.00,
                'reason'      => 'Agent account is suspended.',
            ];
        }

        $maxAmount = self::TIER_LIMITS[$tierLevel] ?? 0.00;

        return [
            'is_eligible' => true,
            'max_amount'  => (float) $maxAmount,
            'reason'      => 'Eligible based on Tier level.',
        ];
    }
}
