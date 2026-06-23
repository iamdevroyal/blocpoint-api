<?php

namespace App\Modules\Stablecoin\Services;

/**
 * Generic HMAC signing/verification service.
 * Supports Yellow Card's signature format: HMAC-SHA256(timestamp + '.' + body, secret).
 */
class HmacService
{
    /**
     * Sign a payload with the given secret.
     *
     * @param  string $payload
     * @param  string $secret
     * @return string  HMAC-SHA256 hex digest
     */
    public function sign(string $payload, string $secret): string
    {
        return hash_hmac('sha256', $payload, $secret);
    }

    /**
     * Verify a signature against a payload and secret.
     *
     * @param  string $payload
     * @param  string $signature
     * @param  string $secret
     * @return bool
     */
    public function verify(string $payload, string $signature, string $secret): bool
    {
        $expected = hash_hmac('sha256', $payload, $secret);
        return hash_equals($expected, $signature);
    }

    /**
     * Verify a Yellow Card webhook signature.
     * Format: HMAC-SHA256(timestamp + '.' + rawBody, secret)
     *
     * Also enforces a 5-minute replay window.
     *
     * @param  string $timestamp  Unix epoch from X-YC-Timestamp header
     * @param  string $rawBody    Raw request body
     * @param  string $signature  From X-YC-Signature header
     * @return bool
     */
    public function verifyYellowCard(string $timestamp, string $rawBody, string $signature): bool
    {
        // Reject if timestamp is older than 5 minutes (replay protection)
        if (abs(time() - (int) $timestamp) > 300) {
            return false;
        }

        // Prefer explicit test override, then fallback to secret_key from config/services.php
        $secret  = config('services.yellowcard.secret', config('services.yellowcard.secret_key', ''));
        $payload = $timestamp . '.' . $rawBody;

        return $this->verify($payload, $signature, $secret);
    }
}
