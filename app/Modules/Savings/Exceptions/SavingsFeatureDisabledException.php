<?php

namespace App\Modules\Savings\Exceptions;

use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Thrown when a request targets a savings product that is disabled via feature flags.
 *
 * Returns HTTP 503 Service Unavailable to communicate a temporary product suspension.
 */
class SavingsFeatureDisabledException extends HttpException
{
    /**
     * @param  string $message
     */
    public function __construct(string $message = 'This savings product is currently unavailable.')
    {
        parent::__construct(503, $message);
    }
}
