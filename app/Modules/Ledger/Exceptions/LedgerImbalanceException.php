<?php

namespace App\Modules\Ledger\Exceptions;

use RuntimeException;

/**
 * Thrown when a ledger entry's debits do not equal its credits.
 * This is a critical financial integrity error that must never be swallowed.
 */
class LedgerImbalanceException extends RuntimeException
{
    public function __construct(
        public readonly float  $totalDebits,
        public readonly float  $totalCredits,
        string $correlationId = ''
    ) {
        parent::__construct(
            "Ledger imbalance for correlation [{$correlationId}]: " .
            "debits={$totalDebits} credits={$totalCredits}"
        );
    }
}
