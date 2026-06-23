<?php

namespace App\Modules\Auth\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class PlayIntegrityService
{
    /**
     * Verify the integrity token from the Android device.
     */
    public function verify(string $token): bool
    {
        // Disabled unless explicitly enabled (many clients will be PWA during MVP)
        if (!config('services.play_integrity.enabled', false)) {
            return true;
        }

        // Fail open only in local/testing to avoid blocking dev when credentials are absent
        if (! config('services.play_integrity.project_id')) {
            if (app()->environment('local', 'testing')) {
                Log::warning('Play Integrity project ID not configured. Skipping verification (non-prod).');
                return true;
            }

            Log::error('Play Integrity enabled but not configured.');
            return false;
        }

        try {
            // NOTE: Real Play Integrity verification requires an OAuth2 access token for a service account.
            // This MVP implementation assumes an upstream gateway / proxy injects auth, or that this
            // endpoint is replaced with a proper Google-authenticated client before production rollout.
            $response = Http::post('https://playintegrity.googleapis.com/v1/decodeIntegrityToken', [
                'integrity_token' => $token,
            ]);

            if (! $response->successful()) {
                Log::error('Play Integrity API call failed', ['response' => $response->body()]);
                return false;
            }

            $verdict = $response->json('tokenPayloadExternal.deviceIntegrity.deviceRecognitionVerdict');

            // Documentation says we look for MEETS_DEVICE_INTEGRITY
            return in_array('MEETS_DEVICE_INTEGRITY', $verdict ?? []);
        } catch (\Exception $e) {
            Log::error('Play Integrity verification error', ['error' => $e->getMessage()]);
            return false;
        }
    }
}
