<?php

namespace App\Modules\Auth\Services;

use App\Modules\Agent\Repositories\EloquentAgentRepository;
use App\Modules\Notification\Services\SmsService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * OTP Service (phone verification)
 *
 * Stores OTP hashes in cache (Redis recommended) with TTL.
 * Designed for MVP: no DB table needed, but still production-safe if cache is shared.
 */
class OtpService
{
    public function __construct(
        protected SmsService $smsService,
        protected EloquentAgentRepository $agentRepository
    ) {
    }

    public function requestOtp(string $phone, string $purpose = 'register'): array
    {
        // Check if user already exists for registration
        if ($purpose === 'register') {
            $existingAgent = $this->agentRepository->findByPhone($phone);
            if ($existingAgent) {
                throw ValidationException::withMessages([
                    'phone' => ['This phone number is already registered. Please log in.'],
                ]);
            }
        }

        $code = (string) random_int(100000, 999999);
        $ttl  = (int) config('blocpoint.auth.otp_ttl_seconds', 300);

        Cache::put($this->otpCacheKey($phone, $purpose), Hash::make($code), $ttl);
        Cache::forget($this->verifiedCacheKey($phone, $purpose));

        $this->smsService->send($phone, "BlocPoint OTP: {$code}. Expires in " . intval($ttl / 60) . " minutes.");

        // ── DEV CONVENIENCE ────────────────────────────────────────────────────
        // Log the raw OTP code when running locally so it can be copied from
        // storage/logs/laravel.log without needing a real SMS provider.
        // This block is intentionally verbose so it's easy to spot in the logs.
        if (!app()->isProduction()) {
            \Illuminate\Support\Facades\Log::warning('[OTP_DEBUG] ⚠ DEV ONLY — DO NOT SHIP TO PROD', [
                'phone'   => $phone,
                'purpose' => $purpose,
                'code'    => $code,
                'expires' => now()->addSeconds($ttl)->toIso8601String(),
            ]);
        }

        // Only expose OTP in tests to avoid brittle SMS mocking.
        if (app()->environment('testing')) {
            return ['sent' => true, 'ttl_seconds' => $ttl, 'debug_code' => $code];
        }

        return ['sent' => true, 'ttl_seconds' => $ttl];
    }

    public function verifyOtp(string $phone, string $code, string $purpose = 'register'): array
    {
        $key  = $this->otpCacheKey($phone, $purpose);
        $hash = Cache::get($key);

        if (!$hash || !Hash::check($code, $hash)) {
            throw ValidationException::withMessages([
                'code' => ['Invalid or expired OTP code.'],
            ]);
        }

        Cache::forget($key);

        $verifiedTtl = (int) config('blocpoint.auth.otp_verified_ttl_seconds', 600);
        $verifiedKey = $this->verifiedCacheKey($phone, $purpose);
        Cache::put($verifiedKey, true, $verifiedTtl);

        // Return an optional one-time token for stateless follow-up calls
        $token = Str::random(40);
        Cache::put($this->verifiedTokenCacheKey($token), [
            'phone' => $phone,
            'purpose' => $purpose,
        ], $verifiedTtl);

        return [
            'verified' => true,
            'verified_ttl_seconds' => $verifiedTtl,
            'otp_token' => $token,
        ];
    }

    public function assertOtpVerified(string $phone, string $purpose = 'register', ?string $otpToken = null): void
    {
        if (!$this->isOtpRequired()) {
            return;
        }

        // Token-based verification (preferred for stateless clients)
        if ($otpToken) {
            $payload = Cache::get($this->verifiedTokenCacheKey($otpToken));
            if (is_array($payload) && ($payload['phone'] ?? null) === $phone && ($payload['purpose'] ?? null) === $purpose) {
                return;
            }
        }

        // Cache-flag verification (works for multi-step flows on shared cache)
        if (Cache::get($this->verifiedCacheKey($phone, $purpose)) === true) {
            return;
        }

        throw ValidationException::withMessages([
            'phone' => ['OTP verification required.'],
        ]);
    }

    private function isOtpRequired(): bool
    {
        return (bool) config('blocpoint.auth.otp_required', true);
    }

    private function otpCacheKey(string $phone, string $purpose): string
    {
        return "otp:{$purpose}:" . sha1($phone);
    }

    private function verifiedCacheKey(string $phone, string $purpose): string
    {
        return "otp:verified:{$purpose}:" . sha1($phone);
    }

    private function verifiedTokenCacheKey(string $token): string
    {
        return "otp:token:" . sha1($token);
    }
}


