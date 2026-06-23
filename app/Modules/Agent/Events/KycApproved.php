<?php

namespace App\Modules\Agent\Events;

use App\Modules\Agent\Models\Agent;
use App\Modules\Agent\Models\KycCase;

/**
 * Fired after a KYC case is approved by an admin reviewer.
 * Triggers:
 *  - SendKycApprovedNotificationListener (SMS to agent)
 *  - (Future) Wallet module: unlock higher transfer limits
 */
class KycApproved
{
    /**
     * @param  Agent    $agent    The agent whose KYC was approved
     * @param  KycCase  $kycCase  The approved KYC case
     */
    public function __construct(
        public readonly Agent   $agent,
        public readonly KycCase $kycCase
    ) {}
}
