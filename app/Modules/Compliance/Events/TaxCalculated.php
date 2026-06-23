<?php

namespace App\Modules\Compliance\Events;

use App\Modules\Compliance\Models\TaxRecord;

/**
 * Fired after a tax amount is calculated for a transaction.
 * Reserved for future audit/notification listeners.
 */
class TaxCalculated
{
    public function __construct(
        public readonly TaxRecord $record
    ) {}
}
