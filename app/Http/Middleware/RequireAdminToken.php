<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireAdminToken
{
    /**
     * Ensure the authenticated Sanctum token has the 'role:admin' ability.
     *
     * Prevents agent tokens (which use ability '*' scoped to agents) from
     * being used to access admin-only endpoints. Called after auth:sanctum
     * has already resolved the authenticatable user.
     *
     * @param  Request  $request
     * @param  Closure  $next
     * @return Response
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (!$user || !$user->tokenCan('role:admin')) {
            return response()->json([
                'message' => 'This endpoint requires an admin access token.',
            ], 403);
        }

        return $next($request);
    }
}
