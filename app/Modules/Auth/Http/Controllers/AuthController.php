<?php

namespace App\Modules\Auth\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Agent\Models\Agent;
use App\Modules\Auth\Http\Requests\ChangePinRequest;
use App\Modules\Auth\Http\Requests\LoginRequest;
use App\Modules\Auth\Http\Requests\QuickLoginRequest;
use App\Modules\Auth\Http\Requests\RequestOtpRequest;
use App\Modules\Auth\Http\Requests\RegisterRequest;
use App\Modules\Auth\Http\Requests\ResetPinRequest;
use App\Modules\Auth\Http\Requests\SetupPinRequest;
use App\Modules\Auth\Http\Requests\VerifyOtpRequest;
use App\Modules\Auth\Http\Resources\AuthResource;
use App\Modules\Auth\Services\AuthService;
use App\Modules\Auth\Services\OtpService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AuthController extends Controller
{
    use ApiResponse;

    public function __construct(
        protected AuthService $authService,
        protected OtpService $otpService
    ) {
    }

    /**
     * Request an OTP for phone verification (registration).
     */
    public function requestOtp(RequestOtpRequest $request): JsonResponse
    {
        $result = $this->otpService->requestOtp(
            $request->input('phone'),
            $request->input('purpose', 'register')
        );

        return $this->success($result);
    }

    /**
     * Verify an OTP and return an otp_token for follow-up onboarding calls.
     */
    public function verifyOtp(VerifyOtpRequest $request): JsonResponse
    {
        $result = $this->otpService->verifyOtp(
            $request->input('phone'),
            $request->input('code'),
            $request->input('purpose', 'register')
        );

        return $this->success($result);
    }

    /**
     * Authenticate an agent with phone and PIN.
     *
     * Returns a short-lived Sanctum token (15 min) and agent details.
     */
    public function login(LoginRequest $request): JsonResponse
    {
        $result = $this->authService->login(
            $request->validated(),
            $request->ip()
        );

        // Eager-load profile so AuthResource can include name fields
        $result['agent']->load('profile');

        return $this->success(
            new AuthResource($result['agent'], $result['token'], $result['expires_at'])
        );
    }

    /**
     * Register a new agent account.
     *
     * All steps — agent creation, profile, device binding, wallet provisioning
     * event, and token issuance — are wrapped in a single DB transaction. If any
     * step fails (e.g. token table schema issue), the entire registration rolls
     * back so the phone number is not left orphaned in the database.
     */
    public function register(RegisterRequest $request): JsonResponse
    {
        [$agent, $tokenResult] = DB::connection('core')->transaction(function () use ($request) {
            $agent = $this->authService->register($request->validated());

            // Issue an initial token inside the transaction — if this fails,
            // the agent, profile, device, and wallet records all roll back.
            $tokenResult = $agent->createToken(
                name: "device:{$request->input('device_id')}",
                abilities: ['*'],
                expiresAt: now()->addMinutes(15)
            );

            return [$agent, $tokenResult];
        });

        // Eager-load outside the transaction to avoid any lock contention
        $agent->load(['tier', 'profile']);

        return $this->created(
            new AuthResource($agent, $tokenResult->plainTextToken, $tokenResult->accessToken->expires_at)
        );
    }

    /**
     * Setup PIN for a newly verified phone (alias for register flow).
     *
     * Same atomic transaction guarantee as register().
     *   request-otp → verify-otp → setup-pin
     */
    public function setupPin(SetupPinRequest $request): JsonResponse
    {
        [$agent, $tokenResult] = DB::connection('core')->transaction(function () use ($request) {
            $agent = $this->authService->register($request->validated());

            $tokenResult = $agent->createToken(
                name: "device:{$request->input('device_id')}",
                abilities: ['*'],
                expiresAt: now()->addMinutes(15)
            );

            return [$agent, $tokenResult];
        });

        $agent->load(['tier', 'profile']);

        return $this->created(
            new AuthResource($agent, $tokenResult->plainTextToken, $tokenResult->accessToken->expires_at)
        );
    }

    /**
     * Revoke the current Sanctum token.
     */
    public function logout(Request $request): JsonResponse
    {
        $this->authService->logout($request);

        return $this->noContent();
    }

    /**
     * Refresh the current Sanctum token.
     *
     * Revokes the old token and issues a fresh 15-minute token.
     * Should be called before the current token expires.
     */
    public function refresh(Request $request): JsonResponse
    {
        $result = $this->authService->refreshToken($request);

        return $this->success($result);
    }

    /**
     * Return the currently authenticated agent's profile.
     *
     * Used by the frontend after a page refresh to re-hydrate the local
     * user object from the server instead of trusting stale localStorage.
     * Returns the same AuthResource shape as login/register.
     *
     * GET /api/v1/auth/me
     */
    public function me(Request $request): JsonResponse
    {
        /** @var \App\Modules\Agent\Models\Agent $agent */
        $agent = $request->user()->load(['tier', 'profile']);

        // We return the current token string so the client can persist it if
        // it was restored from storage (token itself doesn't change here).
        $token     = $request->bearerToken();
        $expiresAt = $agent->currentAccessToken()?->expires_at;

        return $this->success(
            new AuthResource($agent, $token, $expiresAt)
        );
    }

    /**
     * Change PIN for an authenticated agent.
     */
    public function changePin(ChangePinRequest $request): JsonResponse
    {
        /** @var Agent $agent */
        $agent = $request->user();

        $this->authService->changePin(
            $agent,
            $request->input('old_pin'),
            $request->input('new_pin')
        );

        return $this->noContent();
    }

    /**
     * Step 1 of forgot-PIN flow: send an OTP for PIN reset.
     *
     * Delegates to requestOtp() with purpose='reset_pin' so the
     * OTP cache key is isolated from registration OTPs.
     *
     * POST /api/v1/auth/forgot-pin
     * Body: { phone: '+234...' }
     */
    public function forgotPin(RequestOtpRequest $request): JsonResponse
    {
        $result = $this->otpService->requestOtp(
            $request->input('phone'),
            'reset_pin'
        );

        return $this->success($result);
    }

    /**
     * Step 3 of forgot-PIN flow: set a new PIN using the verified otp_token.
     *
     * The otp_token is the value returned by POST /auth/verify-otp when
     * called with purpose='reset_pin'. It acts as a server-side proof that
     * the phone number was verified, without requiring an active session.
     *
     * POST /api/v1/auth/reset-pin
     * Body: { phone, otp_token, new_pin, new_pin_confirmation }
     */
    public function resetPin(ResetPinRequest $request): JsonResponse
    {
        $this->authService->resetPin(
            $request->input('phone'),
            $request->input('new_pin'),
            $request->input('otp_token')
        );

        return $this->success(['message' => 'PIN reset successfully. Please log in with your new PIN.']);
    }

    /**
     * PIN-only quick login for returning agents on a known device.
     *
     * After the first full login, the mobile app should use this endpoint
     * whenever the session expires or the app is locked. The server looks
     * up the agent via the device fingerprint and only requires the 4-digit
     * PIN (or a biometric-backed PIN from the device secure enclave).
     *
     * Falls back to the full login flow if the device is unrecognised.
     */
    public function quickLogin(QuickLoginRequest $request): JsonResponse
    {
        \Illuminate\Support\Facades\Log::debug('AuthController::quickLogin invoked', [
            'input' => $request->all(),
            'device_id_header' => $request->header('X-Device-Id'),
        ]);

        $result = $this->authService->quickLogin(
            $request->input('device_id'),
            $request->input('pin'),
            $request->ip()
        );

        return $this->success(
            new AuthResource($result['agent'], $result['token'], $result['expires_at'])
        );
    }
}
