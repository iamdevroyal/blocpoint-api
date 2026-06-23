<?php

namespace App\Modules\Compliance\Events;

use App\Modules\Compliance\Models\FIRSSubmission;

/**
 * Fired when a FIRS tax remittance attempt fails.
 * Triggers notification to agent and operations team.
 */
class TaxPaymentFailed
{
    public function __construct(
        public readonly FIRSSubmission $submission,
        public readonly string         $reason
    ) {}
}
