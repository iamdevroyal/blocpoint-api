<?php

namespace App\Modules\Agent\Events;

use App\Modules\Agent\Models\Agent;
use App\Modules\Agent\Models\KycCase;

/**
 * Fired after a KYC case is submitted by an agent.
 * Triggers:
 *  - SendKycSubmittedNotificationListener (SMS to agent)
 *  - (Future) Notification to admin review queue
 */
class KycSubmitted
{
    /**
     * @param  Agent    $agent    The agent who submitted the case
     * @param  KycCase  $kycCase  The newly created KYC case
     */
    public function __construct(
        public readonly Agent   $agent,
        public readonly KycCase $kycCase
    ) {}
}
