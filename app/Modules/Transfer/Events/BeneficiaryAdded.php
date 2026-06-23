<?php

namespace App\Modules\Transfer\Events;

use App\Modules\Transfer\Models\Beneficiary;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Fired when a new beneficiary is saved.
 */
class BeneficiaryAdded
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public readonly Beneficiary $beneficiary
    ) {}
}
