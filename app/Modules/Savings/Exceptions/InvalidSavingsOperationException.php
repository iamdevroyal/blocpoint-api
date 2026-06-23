<?php

namespace App\Modules\Savings\Exceptions;

use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Thrown for invalid savings operations — e.g. funding an achieved goal,
 * breaking a plan that is already matured, or exceeding tenure limits.
 *
 * Returns HTTP 422 Unprocessable Entity.
 */
class InvalidSavingsOperationException extends HttpException
{
    /**
     * @param  string $message
     */
    public function __construct(string $message = 'Invalid savings operation.')
    {
        parent::__construct(422, $message);
    }
}
