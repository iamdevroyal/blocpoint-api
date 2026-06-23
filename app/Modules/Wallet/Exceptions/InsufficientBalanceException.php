<?php

namespace App\Modules\Wallet\Exceptions;

use RuntimeException;

/**
 * Thrown when a wallet debit is attempted with insufficient available balance.
 */
class InsufficientBalanceException extends RuntimeException
{
    public function __construct(
        public readonly string $walletId,
        public readonly float  $requested,
        public readonly float  $available
    ) {
        parent::__construct(
            "Insufficient balance in wallet [{$walletId}]: " .
            "requested={$requested}, available={$available}"
        );
    }
}
