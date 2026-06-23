<?php

namespace App\Modules\Savings\Exceptions;

use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Thrown when a debit or withdrawal operation exceeds the vault's available balance.
 *
 * Returns HTTP 422 Unprocessable Entity to the API client.
 */
class InsufficientSavingsBalanceException extends HttpException
{
    /**
     * @param  string $message  Human-readable message for the API consumer
     */
    public function __construct(string $message = 'Insufficient savings balance.')
    {
        parent::__construct(422, $message);
    }
}
