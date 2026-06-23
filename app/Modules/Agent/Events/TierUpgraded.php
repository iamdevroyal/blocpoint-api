<?php

namespace App\Modules\Agent\Events;

use App\Modules\Agent\Models\Agent;
use App\Modules\Agent\Models\Tier;

/**
 * Fired when an agent's tier is upgraded after KYC approval.
 */
class TierUpgraded
{
    /**
     * @param  Agent  $agent    The agent who was upgraded
     * @param  Tier   $oldTier  Tier before upgrade
     * @param  Tier   $newTier  Tier after upgrade
     */
    public function __construct(
        public readonly Agent $agent,
        public readonly Tier  $oldTier,
        public readonly Tier  $newTier
    ) {}
}
