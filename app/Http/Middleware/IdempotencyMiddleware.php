<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

/**
 * Ensures that POST/PUT/DELETE requests with the same Idempotency-Key
 * are only processed once. Caches the response for 24 hours.
 */
class IdempotencyMiddleware
{
    /**
     * Handle an incoming request.
     *
     * Requires an Idempotency-Key header on state-changing requests.
     * Returns cached response on duplicate key; caches new responses.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \Closure  $next
     * @return \Symfony\Component\HttpFoundation\Response
     */
    public function handle(Request $request, Closure $next): Response
    {
        // Only enforce on state-changing methods
        if (! in_array($request->method(), ['POST', 'PUT', 'PATCH', 'DELETE'])) {
            return $next($request);
        }

        $key = $request->header('Idempotency-Key');

        if (! $key) {
            return response()->json([
                'error' => 'Idempotency-Key header is required for this request.',
            ], 400);
        }

        $cacheKey = 'idempotency:' . $key;

        // Return cached response if this key was already processed
        $cached = Cache::get($cacheKey);

        if ($cached) {
            return response()->json($cached['body'], $cached['status'])
                ->withHeaders(['X-Idempotent-Replay' => 'true']);
        }

        /** @var \Illuminate\Http\JsonResponse $response */
        $response = $next($request);

        // Cache successful responses for 24 hours
        if ($response->isSuccessful() || $response->isClientError()) {
            Cache::put($cacheKey, [
                'body' => $response->getData(true),
                'status' => $response->status(),
            ], now()->addHours(24));
        }

        return $response;
    }
}
