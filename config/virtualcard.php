<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Virtual Card Provider
    |--------------------------------------------------------------------------
    | Which card issuing provider to use. Swap value to switch providers
    | without changing any business logic.
    | Supported: "bridgecard"
    */
    'provider' => env('VIRTUAL_CARD_PROVIDER', 'bridgecard'),

    /*
    |--------------------------------------------------------------------------
    | FX Rate Cache TTL (seconds)
    |--------------------------------------------------------------------------
    */
    'fx_rate_cache_ttl' => (int) env('VIRTUAL_CARD_FX_RATE_CACHE_TTL', 60),

    /*
    |--------------------------------------------------------------------------
    | Card Creation Min Funding (cents)
    |--------------------------------------------------------------------------
    | Minimum funding required at card creation time per Bridgecard rules.
    */
    'min_funding' => [
        '500000'  => 300,   // $5,000 limit card → min $3.00 (300 cents)
        '1000000' => 400,   // $10,000 limit card → min $4.00 (400 cents)
    ],

    /*
    |--------------------------------------------------------------------------
    | Evervault Relay URL (for frontend card detail reveal)
    |--------------------------------------------------------------------------
    */
    'evervault_relay_url' => env(
        'BRIDGECARD_EVERVAULT_RELAY_URL',
        'https://issuecards-api-bridgecard-co.relay.evervault.com/v1/issuing'
    ),

];
