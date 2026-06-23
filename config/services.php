<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | BlocPoint Service Integrations
    |--------------------------------------------------------------------------
    */

    // SoftPOS Kotlin Microservice (PCI MPoC compliance)
    'softpos' => [
        'url' => env('SOFTPOS_SERVICE_URL', 'http://localhost:8081'),
        'api_key' => env('SOFTPOS_API_KEY'),
        'timeout' => env('SOFTPOS_TIMEOUT', 30),
    ],

    // NIP (Nigeria Inter-Bank Payment) Transfer Provider
    'nip' => [
        'url' => env('NIP_PROVIDER_URL'),
        'api_key' => env('NIP_API_KEY'),
        'secret_key' => env('NIP_SECRET_KEY'),
        'timeout' => env('NIP_TIMEOUT', 30),
    ],

    // Yellow Card Stablecoin Integration
    'yellowcard' => [
        'url'        => env('YELLOWCARD_API_URL', 'https://api.yellowcard.io/v1'),
        'base_url'   => env('YELLOWCARD_API_URL', 'https://api.yellowcard.io/v1'),
        'api_key'    => env('YELLOWCARD_API_KEY'),
        'secret_key' => env('YELLOWCARD_SECRET_KEY'),
        'timeout'    => env('YELLOWCARD_TIMEOUT', 30),
        'mock'       => env('YELLOWCARD_MOCK', true), // Force mock responses during dev

        // Comma-separated list of allowed Yellow Card webhook IPs (production).
        // Leave empty in local/testing to disable IP enforcement.
        'webhook_ips' => array_filter(explode(',', (string) env('YELLOWCARD_WEBHOOK_IPS', ''))),
    ],

    // FIRS Tax Compliance Integration
    'firs' => [
        // Base URL for the FIRS API (sandbox vs production).
        // Note: `FIRSIntegrationService` accepts either `url` or `base_url`.
        'url' => env('FIRS_API_URL'),
        'base_url' => env('FIRS_API_URL'),

        // Bearer/API key for authenticating to FIRS.
        'api_key' => env('FIRS_API_KEY'),

        // HMAC secret used to sign requests (PRD requirement).
        'hmac_secret' => env('FIRS_HMAC_SECRET'),

        // Comma-separated list of allowed webhook source IPs (production).
        // Leave empty in local/testing to disable IP enforcement.
        'webhook_ips' => array_filter(explode(',', (string) env('FIRS_WEBHOOK_IPS', ''))),

        // Optional default platform TIN (agent-specific TIN is collected in settings).
        'tin' => env('FIRS_TIN'),

        'timeout' => env('FIRS_TIMEOUT', 30),
    ],

    // Google Play Integrity (Android device verification)
    'play_integrity' => [
        'enabled' => env('PLAY_INTEGRITY_ENABLED', false),
        'project_id' => env('PLAY_INTEGRITY_PROJECT_ID'),
        'decryption_key' => env('PLAY_INTEGRITY_DECRYPTION_KEY'),
        'verification_key' => env('PLAY_INTEGRITY_VERIFICATION_KEY'),
    ],

    // SMS Provider (Termii primary, Twilio fallback)
    'sms' => [
        'provider' => env('SMS_PROVIDER', 'termii'),
        'api_key' => env('SMS_API_KEY'),
        'sender_id' => env('SMS_SENDER_ID', 'BlocPoint'),
        'url' => env('SMS_URL', 'https://v3.api.termii.com'),
    ],

    // Termii (primary) — used by Notification\\SmsService
    'termii' => [
        'url' => env('TERMII_URL', 'https://v3.api.termii.com'),
        'api_key' => env('TERMII_API_KEY'),
        'sender_id' => env('TERMII_SENDER_ID', env('SMS_SENDER_ID', 'BlocPoint')),
    ],

    // Twilio (fallback) — used by Notification\\SmsService
    'twilio' => [
        'sid' => env('TWILIO_SID'),
        'token' => env('TWILIO_TOKEN'),
        'from' => env('TWILIO_FROM'),
    ],

    // ExchangeRate-API (fiat-to-fiat live rates)
    'exchangerate' => [
        'api_key'  => env('EXCHANGE_RATE_API_KEY'),
        'base_url' => env('EXCHANGE_RATE_API_URL', 'https://v6.exchangerate-api.com/v6'),
    ],

    // Conversion fee settings
    'conversion' => [
        'fee_percent' => env('CONVERSION_FEE_PERCENT', 0.005), // 0.5% default
    ],

    // Bridgecard Virtual Card Integration
    'bridgecard' => [
        'api_key'        => env('BRIDGECARD_API_KEY'),
        'secret_key'     => env('BRIDGECARD_SECRET_KEY'),
        'webhook_secret' => env('BRIDGECARD_WEBHOOK_SECRET'),
        'base_url'       => env('BRIDGECARD_BASE_URL', 'https://issuecards.api.bridgecard.co/v1/issuing/sandbox'),
        'production_url' => env('BRIDGECARD_PRODUCTION_URL', 'https://issuecards.api.bridgecard.co/v1/issuing'),
        'timeout'        => env('BRIDGECARD_TIMEOUT', 60),
    ],

    // Deployment Webhook Secret
    'deployment' => [
        'secret' => env('DEPLOYMENT_SECRET'),
    ],

];
