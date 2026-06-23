<?php

namespace App\Modules\Compliance\Events;

use App\Modules\Compliance\Models\TaxSummary;

/**
 * Fired when a tax report/summary is generated or refreshed.
 */
class TaxReportGenerated
{
    public function __construct(
        public readonly TaxSummary $summary
    ) {}
}
