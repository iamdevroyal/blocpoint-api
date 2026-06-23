<?php

namespace App\Modules\Compliance\Events;

use App\Modules\Compliance\Models\TaxRecord;

/**
 * Fired when taxable income is recorded from a transaction.
 * Triggers UpdateTaxSummaryListener to refresh the monthly summary.
 */
class IncomeRecorded
{
    public function __construct(
        public readonly TaxRecord $record
    ) {}
}
