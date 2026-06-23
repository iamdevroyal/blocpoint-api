<?php

namespace App\Modules\Agent\Events;

use App\Modules\Agent\Models\Agent;
use App\Modules\Agent\Models\KycCase;

/**
 * Fired after a KYC case is rejected by an admin reviewer.
 * Triggers:
 *  - SendKycRejectedNotificationListener (SMS to agent with reason)
 */
class KycRejected
{
    /**
     * @param  Agent    $agent    The agent whose KYC was rejected
     * @param  KycCase  $kycCase  The rejected KYC case
     * @param  string   $reason   Human-readable rejection reason
     */
    public function __construct(
        public readonly Agent   $agent,
        public readonly KycCase $kycCase,
        public readonly string  $reason
    ) {}
}
