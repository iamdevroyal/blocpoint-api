<?php

use App\Http\Middleware\CorrelationIdMiddleware;
use App\Http\Middleware\IdempotencyMiddleware;
use App\Http\Middleware\RequireAdminToken;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        apiPrefix: 'api/v1',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Global middleware applied to all API requests
        $middleware->api(prepend: [
            CorrelationIdMiddleware::class,
        ]);

        // Named middleware aliases for route-level use
        $middleware->alias([
            'idempotent'  => IdempotencyMiddleware::class,
            'admin.token' => RequireAdminToken::class,
        ]);

        // Sanctum stateful domains — required for admin session-based auth.
        // Agent API routes use Bearer tokens and are excluded from CSRF below.
        $middleware->statefulApi();

        // Exclude all agent Bearer-token routes from CSRF verification.
        // Admin routes are also excluded — they now use Sanctum Bearer tokens
        // (migrated from sessions), which are inherently CSRF-proof.
        $middleware->validateCsrfTokens(except: [

            // ── Admin Auth (Bearer-token — migrated from session 2026-03-20) ──
            'api/v1/admin/auth/*',

            // ── All Admin management routes ───────────────────────────────────
            'api/v1/admin/*',

            // ── Auth (agent) ──────────────────────────────────────────────
            'api/v1/auth/request-otp',
            'api/v1/auth/verify-otp',
            'api/v1/auth/register',
            'api/v1/auth/setup-pin',
            'api/v1/auth/login',
            'api/v1/auth/quick-login',
            'api/v1/auth/logout',
            'api/v1/auth/refresh',
            'api/v1/auth/change-pin',
            'api/v1/auth/me',
            'api/v1/auth/forgot-pin',   // forgot-PIN OTP request (unauthenticated)
            'api/v1/auth/reset-pin',    // forgot-PIN final reset  (unauthenticated)

            // ── Agent profile, KYC, referrals, settings ───────────────────
            'api/v1/agents/*',

            // ── Wallets ───────────────────────────────────────────────────
            'api/v1/wallets*',

            // ── Transactions ──────────────────────────────────────────────
            'api/v1/transactions*',

            // ── Transfers & Beneficiaries ─────────────────────────────────
            'api/v1/transfers*',

            // ── Payments (SoftPOS) ────────────────────────────────────────
            'api/v1/payments*',

            // ── Notifications ─────────────────────────────────────────────
            'api/v1/notifications*',

            // ── Gift Cards ────────────────────────────────────────────────
            'api/v1/gift-cards*',

            // ── Stablecoins & YC ──────────────────────────────────────────
            'api/v1/stablecoins*',
            'api/v1/remittance*',
            'api/v1/webhooks/yellowcard',

            // ── Disputes ──────────────────────────────────────────────────
            'api/v1/disputes*',

            // ── Tax / Compliance ──────────────────────────────────────────
            'api/v1/tax*',

            // ── Lending ───────────────────────────────────────────────────
            'api/v1/lending*',

            // ── Reporting (agent) ─────────────────────────────────────────
            'api/v1/reporting*',

            // ── Public webhooks (HMAC-verified inside controllers) ────────
            'api/v1/webhooks/*',

            // ── Public waitlist ───────────────────────────────────────────
            'api/v1/waitlist/join',

            // ── Conversions ───────────────────────────────────────────────
            'api/v1/conversions*',

            // ── Virtual Cards ─────────────────────────────────────────────
            'api/v1/cards*',
            'api/v1/webhooks/bridgecard',

            // ── Savings ───────────────────────────────────────────────────
            'api/v1/savings*',

            // ── Health check ──────────────────────────────────────────────
            'api/v1/health',
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // ── Return JSON for unauthenticated API requests ──────────────────────
        // Without this, auth:sanctum redirects to the named route 'login'
        // (which doesn't exist in this API-only app), causing 302 → 404.
        $exceptions->render(function (\Illuminate\Auth\AuthenticationException $e, $request) {
            if ($request->is('api/*')) {
                return response()->json([
                    'message' => 'Unauthenticated. Please log in to continue.',
                ], 401);
            }
        });

        // ── Return JSON for 404 on API requests instead of HTML ───────────────
        $exceptions->render(function (\Symfony\Component\HttpKernel\Exception\NotFoundHttpException $e, $request) {
            if ($request->is('api/*')) {
                return response()->json([
                    'message' => 'The requested resource was not found.',
                ], 404);
            }
        });
    })->create();
