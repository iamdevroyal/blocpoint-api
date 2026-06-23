<?php

namespace App\Modules\Savings\Exceptions;

use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Thrown when an idempotency key collision is detected.
 *
 * Returns HTTP 422 so the client knows the operation was already processed.
 * The original response should be returned from cache when possible.
 */
class DuplicateSavingsTransactionException extends HttpException
{
    /**
     * @param  string $ref  The duplicate transaction reference
     */
    public function __construct(string $ref = '')
    {
        $message = $ref
            ? "Duplicate transaction detected (ref: {$ref}). This operation was already processed."
            : 'Duplicate transaction detected. This operation was already processed.';

        parent::__construct(422, $message);
    }
}
