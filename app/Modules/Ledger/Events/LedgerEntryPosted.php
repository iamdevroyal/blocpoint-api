<?php

namespace App\Modules\Ledger\Events;

use App\Modules\Ledger\Models\LedgerEntry;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Fired after a balanced ledger entry is successfully committed to the database.
 * Consumers: Risk module (anomaly detection), Reporting module (analytics).
 */
class LedgerEntryPosted
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public readonly LedgerEntry $entry
    ) {}
}
