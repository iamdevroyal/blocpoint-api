<?php

namespace App\Modules\Ledger\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * Fired when a ledger entry cannot be balanced (debits ≠ credits).
 * This is a critical financial integrity alert — consumers should trigger
 * an immediate ops alert and halt further processing.
 *
 * @pending-listener Risk\Listeners\AlertOnBalanceMismatchListener
 */
class BalanceMismatchDetected
{
    use Dispatchable;

    public function __construct(
        public readonly string $correlationId,
        public readonly float  $totalDebits,
        public readonly float  $totalCredits,
        public readonly array  $lines
    ) {}
}
