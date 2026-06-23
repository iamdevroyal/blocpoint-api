<?php

namespace App\Modules\Auth\Services;

use App\Modules\Agent\Events\AgentCreated;
use App\Modules\Agent\Models\Agent;
use App\Modules\Agent\Models\Tier;
use App\Modules\Agent\Repositories\AgentRepositoryInterface;
use App\Modules\Auth\Events\AgentLoggedIn;
use App\Modules\Auth\Events\AgentLoggedOut;
use App\Modules\Auth\Events\AgentRegistered;
use App\Modules\Auth\Events\SuspiciousLoginDetected;
use App\Modules\Auth\Models\Device;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

class AuthService
{
    public function __construct(
        protected AgentRepositoryInterface $agentRepository,
        protected DeviceService $deviceService,
        protected PlayIntegrityService $integrityService,
        protected OtpService $otpService
    ) {
    }

    /**
     * Authenticate an agent with phone and PIN.
     *
     * - Verifies play integrity token if provided
     * - Checks device binding and flags new devices as suspicious
     * - Creates a Sanctum token scoped to the device
     * - Dispatches AgentLoggedIn event
     *
     * @param  array   $credentials  phone, pin, device_id, device_info, integrity_token
     * @param  string  $ip           Client IP address
     * @return array{agent: Agent, token: string}
     *
     * @throws \Illuminate\Validation\ValidationException
     */
    public function login(array $credentials, string $ip): array
    {
        // Brute-force protection: max 5 failed attempts per device+IP per 15 min
        $throttleKey = 'login:' . $credentials['device_id'] . '|' . $ip;
        if (RateLimiter::tooManyAttempts($throttleKey, maxAttempts: 5)) {
            $seconds = RateLimiter::availableIn($throttleKey);
            throw ValidationException::withMessages([
                'phone' => ["Too many login attempts. Please try again in {$seconds} seconds."],
            ]);
        }

        $agent = $this->agentRepository->findByPhone($credentials['phone']);

        if (!$agent || !Hash::check($credentials['pin'], $agent->pin_hash)) {
            RateLimiter::hit($throttleKey, decaySeconds: 900); // 15-min window
            throw ValidationException::withMessages([
                'phone' => ['Invalid credentials.'],
            ]);
        }

        if ($agent->status !== 'active') {
            throw ValidationException::withMessages([
                'phone' => ['Your account is not active. Please contact support.'],
            ]);
        }

        // Verify Play Integrity if a token was provided
        if (!empty($credentials['integrity_token'])) {
            if (!$this->integrityService->verify($credentials['integrity_token'])) {
                throw ValidationException::withMessages([
                    'integrity_token' => ['Device integrity check failed.'],
                ]);
            }
        }

        // Clear throttle on success
        RateLimiter::clear($throttleKey);

        $deviceId = $credentials['device_id'];
        $isNewDevice = !$this->deviceService->isKnownDevice($agent, $deviceId);

        // Register or update the device
        $this->deviceService->registerOrUpdate(
            $agent,
            $deviceId,
            $credentials['device_info'] ?? []
        );

        // Flag suspicious logins (new device for existing agent)
        if ($isNewDevice && $agent->devices()->count() > 1) {
            SuspiciousLoginDetected::dispatch($agent, $deviceId, $ip);
        }

        // Create a Sanctum token specific to this device session
        $tokenResult = $agent->createToken(
            name: "device:{$deviceId}",
            abilities: ['*'],
            expiresAt: now()->addMinutes(15)
        );

        AgentLoggedIn::dispatch($agent, $deviceId, $ip);

        return [
            'agent'      => $agent->load(['tier', 'profile']),
            'token'      => $tokenResult->plainTextToken,
            'expires_at' => $tokenResult->accessToken->expires_at,
        ];
    }

    /**
     * Register a new agent.
     *
     * Dispatches AgentRegistered and AgentCreated events.
     * AgentCreated triggers wallet creation via the Wallet module listener.
     *
     * @param  array   $data  phone, pin, device_id, device_info, otp_code?, otp_token?
     * @return Agent
     */
    public function register(array $data): Agent
    {
        // OTP is required for onboarding unless explicitly disabled (e.g. local prototyping)
        if (!empty($data['otp_code'])) {
            // Single-step onboarding: verify OTP inline (consumes the code)
            $this->otpService->verifyOtp($data['phone'], $data['otp_code'], 'register');
        } else {
            // Multi-step onboarding: ensure verify-otp was called earlier
            $this->otpService->assertOtpVerified($data['phone'], 'register', $data['otp_token'] ?? null);
        }

        // Tier 1 is the default on registration (client should not choose tier)
        $tier1 = Tier::where('level', 1)->first();
        if (!$tier1) {
            throw ValidationException::withMessages([
                'tier' => ['Tier 1 is not configured. Please seed tiers and retry.'],
            ]);
        }

        // create is  not yet implemented in the AgentRepositoryInterface and ElequentAgentRepository
        $agent = $this->agentRepository->create([
            'phone'    => $data['phone'],
            'pin_hash' => Hash::make($data['pin']),
            'tier_id'  => $tier1->id,
            'status'   => 'active',
        ]);

        // createAgentProfile is  not yet implemented in the AgentRepositoryInterface and ElequentAgentRepository
        // Store agent profile first_name and last_name
        $this->agentRepository->createAgentProfile([
            'agent_id'    => $agent->id,
            'first_name' => $data['first_name'],
            'last_name' => $data['last_name'],
        ]);


        // Bind the registering device immediately
        $this->deviceService->registerOrUpdate(
            $agent,
            $data['device_id'],
            $data['device_info'] ?? []
        );

        // Link referrer if a valid referral code was supplied at registration
        if (!empty($data['referral_code'])) {
            $referrer = $this->agentRepository->findByReferralCode($data['referral_code']);
            if ($referrer && $referrer->id !== $agent->id) {
                $this->agentRepository->linkReferrer($agent->id, $referrer->id);
            }
        }

        // Dispatch events — AgentCreated triggers wallet creation
        AgentRegistered::dispatch($agent);
        AgentCreated::dispatch($agent);

        return $agent->load('tier');
    }

    /**
     * Change an agent PIN (requires old PIN).
     */
    public function changePin(Agent $agent, string $oldPin, string $newPin): void
    {
        if (!Hash::check($oldPin, $agent->pin_hash)) {
            throw ValidationException::withMessages([
                'old_pin' => ['Incorrect PIN.'],
            ]);
        }

        $agent->update([
            'pin_hash' => Hash::make($newPin),
        ]);
    }

    /**
     * Revoke the current Sanctum token and dispatch logout event.
     *
     * @param  Request  $request
     * @return void
     */
    public function logout(Request $request): void
    {
        /** @var Agent $agent */
        $agent = $request->user();
        $request->user()->currentAccessToken()->delete();

        AgentLoggedOut::dispatch($agent);
    }

    /**
     * Issue a fresh token for the currently authenticated agent.
     *
     * Revokes the old token and issues a new 15-minute token.
     * Typically called before the current token expires.
     *
     * @param  Request  $request
     * @return array{token: string, expires_at: \Carbon\Carbon}
     */
    public function refreshToken(Request $request): array
    {
        /** @var Agent $agent */
        $agent = $request->user();

        // Extract device_id from the current token name (format: "device:{id}")
        $currentTokenName = $agent->currentAccessToken()->name;

        // Revoke current token
        $agent->currentAccessToken()->delete();

        $tokenResult = $agent->createToken(
            name: $currentTokenName,
            abilities: ['*'],
            expiresAt: now()->addMinutes(15)
        );

        return [
            'token'      => $tokenResult->plainTextToken,
            'expires_at' => $tokenResult->accessToken->expires_at,
        ];
    }

    /**
     * Authenticate a returning agent using PIN only, on a known device.
     *
     * This is the "quick login" flow — the agent's phone is not required
     * because the device_id is already bound to their account. This mimics
     * the behaviour of most mobile banking apps where only PIN (or biometrics)
     * is prompted after the app is locked or the session expires.
     *
     * Full logout (phone + PIN) is required if:
     * - The agent explicitly logs out
     * - The device binding is removed by admin
     * - The app is reinstalled (device_id changes)
     *
     * @param  string  $deviceId   The device fingerprint stored during first login
     * @param  string  $pin        The agent's 4-digit PIN
     * @param  string  $ip         Client IP address
     * @return array{agent: Agent, token: string, expires_at: \Carbon\Carbon}
     *
     * @throws \Illuminate\Validation\ValidationException
     */
    public function quickLogin(string $deviceId, string $pin, string $ip): array
    {
        // Brute-force protection: max 5 failed PIN attempts per device per 15 min
        $throttleKey = 'quick-login:' . $deviceId;
        if (RateLimiter::tooManyAttempts($throttleKey, maxAttempts: 5)) {
            $seconds = RateLimiter::availableIn($throttleKey);
            \Illuminate\Support\Facades\Log::warning('QuickLogin Rate Limited', ['device_id' => $deviceId]);
            throw ValidationException::withMessages([
                'pin' => ["Too many attempts. Please try again in {$seconds} seconds."],
            ]);
        }

        // Look up the device binding to find the agent
        $device = Device::where('device_id', $deviceId)->first();

        if (!$device) {
            \Illuminate\Support\Facades\Log::warning('QuickLogin Device Not Bound', ['device_id' => $deviceId]);
            throw ValidationException::withMessages([
                'device_id' => ['Device not recognized. Please log in with your phone number and PIN.'],
            ]);
        }

        $agent = $this->agentRepository->find($device->agent_id);

        if (!$agent) {
            \Illuminate\Support\Facades\Log::warning('QuickLogin Agent Orphaned', ['device_id' => $deviceId, 'agent_id' => $device->agent_id]);
            throw ValidationException::withMessages([
                'device_id' => ['Device not recognized. Please log in with your phone number and PIN.'],
            ]);
        }

        if (!Hash::check($pin, $agent->pin_hash)) {
            RateLimiter::hit($throttleKey, decaySeconds: 900);
            throw ValidationException::withMessages([
                'pin' => ['Incorrect PIN.'],
            ]);
        }

        if ($agent->status !== 'active') {
            throw ValidationException::withMessages([
                'pin' => ['Your account is not active. Please contact support.'],
            ]);
        }

        // Success — clear throttle and update device
        RateLimiter::clear($throttleKey);
        $device->update(['last_active_at' => now()]);

        // Issue a fresh 15-min token
        $tokenResult = $agent->createToken(
            name: "device:{$deviceId}",
            abilities: ['*'],
            expiresAt: now()->addMinutes(15)
        );

        AgentLoggedIn::dispatch($agent, $deviceId, $ip);

        return [
            'agent'      => $agent->load(['tier', 'profile']),
            'token'      => $tokenResult->plainTextToken,
            'expires_at' => $tokenResult->accessToken->expires_at,
        ];
    }
    /**
     * Reset an agent's PIN without requiring an active session.
     *
     * Security flow:
     *   1. POST /auth/forgot-pin  → OTP sent with purpose='reset_pin'
     *   2. POST /auth/verify-otp  → returns otp_token (purpose='reset_pin')
     *   3. POST /auth/reset-pin   → presents otp_token + new PIN → PIN updated
     *
     * After a successful reset:
     * - All existing Sanctum tokens are revoked (forces re-login on all devices)
     * - The agent can immediately log in with the new PIN
     *
     * @param  string $phone     Registered phone number
     * @param  string $newPin    New 4-digit PIN (plain-text; hashed here)
     * @param  string $otpToken  One-time token returned by verifyOtp()
     * @return Agent
     *
     * @throws \Illuminate\Validation\ValidationException
     */
    public function resetPin(string $phone, string $newPin, string $otpToken): Agent
    {
        // 1. Assert OTP was verified for this phone + purpose
        $this->otpService->assertOtpVerified($phone, 'reset_pin', $otpToken);

        // 2. Find the agent
        $agent = $this->agentRepository->findByPhone($phone);

        if (!$agent) {
            throw ValidationException::withMessages([
                'phone' => ['No account found with this phone number.'],
            ]);
        }

        // 3. Update PIN hash
        $agent->pin_hash = Hash::make($newPin);
        $agent->save();

        // 4. Revoke all active tokens — forces re-login on every device
        $agent->tokens()->delete();

        return $agent;
    }
}
