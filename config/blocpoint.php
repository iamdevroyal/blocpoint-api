<?php

return [
    /*
    |--------------------------------------------------------------------------
    | BlocPoint Application Configuration
    |--------------------------------------------------------------------------
    |
    | Central place for BlocPoint-specific settings that don't belong to any
    | vendor package config.
    |
    */

    'auth' => [
        // Enforce OTP verification before allowing PIN setup / registration.
        // Keep enabled in production; SmsService supports a dev-mode logger locally.
        'otp_required' => env('BLOCPOINT_AUTH_OTP_REQUIRED', true),

        // OTP expiry (seconds)
        'otp_ttl_seconds' => env('BLOCPOINT_AUTH_OTP_TTL', 300),

        // How long an OTP verification stays "valid" after a successful verify (seconds)
        // (Allows multi-step onboarding without re-sending OTP.)
        'otp_verified_ttl_seconds' => env('BLOCPOINT_AUTH_OTP_VERIFIED_TTL', 600),
    ],
];


