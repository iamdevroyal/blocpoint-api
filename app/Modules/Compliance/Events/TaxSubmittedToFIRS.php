<?php

namespace App\Modules\Compliance\Events;

use App\Modules\Compliance\Models\FIRSSubmission;

/**
 * Fired after a tax remittance is successfully submitted to FIRS.
 */
class TaxSubmittedToFIRS
{
    public function __construct(
        public readonly FIRSSubmission $submission
    ) {}
}
