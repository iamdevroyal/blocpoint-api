<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Ensures every request has a correlation ID for distributed tracing.
 * Reads from X-Correlation-Id header or generates a UUID.
 */
class CorrelationIdMiddleware
{
    /**
     * Handle an incoming request.
     *
     * Reads or generates a correlation ID and attaches it to the request
     * attributes and response headers for end-to-end tracing.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \Closure  $next
     * @return \Symfony\Component\HttpFoundation\Response
     */
    public function handle(Request $request, Closure $next): Response
    {
        $correlationId = $request->header('X-Correlation-Id', (string) Str::uuid());

        // Make correlation ID available throughout the request lifecycle
        $request->attributes->set('correlation_id', $correlationId);

        /** @var \Symfony\Component\HttpFoundation\Response $response */
        $response = $next($request);

        $response->headers->set('X-Correlation-Id', $correlationId);

        return $response;
    }
}
