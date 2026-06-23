<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Savings Product Interest Rates & Payout Schedules
    |--------------------------------------------------------------------------
    |
    | annual_rate: expressed as a decimal (e.g. 0.05 = 5%)
    | payout_frequency: daily | monthly | maturity
    |
    */
    'products' => [
        'blocflex'  => ['annual_rate' => 0.05, 'payout_frequency' => 'daily'],
        'bloclock'  => ['annual_rate' => 0.10, 'payout_frequency' => 'maturity'],
        'blocgoal'  => ['annual_rate' => 0.12, 'payout_frequency' => 'daily'],
        'blocround' => ['annual_rate' => 0.08, 'payout_frequency' => 'daily'],
    ],

    /*
    |--------------------------------------------------------------------------
    | BlocFlex Settings
    |--------------------------------------------------------------------------
    */
    'min_fund_amount' => 100,
    'min_withdraw_amount' => 100,

    /*
    |--------------------------------------------------------------------------
    | BlocLock Settings
    |--------------------------------------------------------------------------
    */
    'min_bloclock_amount'      => 1000,
    'min_bloclock_tenure_days' => 30,
    'max_bloclock_tenure_days' => 365,

    /*
    |--------------------------------------------------------------------------
    | BlocRound Settings
    |--------------------------------------------------------------------------
    |
    | default_round_triggers: trigger types enabled when a new rule is created.
    | min_balance_after: skip round-up if the wallet would fall below this amount.
    |
    */
    'blocround_daily_cap'           => 5000.00,
    'blocround_monthly_cap'         => 50000.00,
    'blocround_min_balance_after'   => 500.00,
    'default_round_triggers'        => ['transfer_out'],

    /*
    |--------------------------------------------------------------------------
    | Feature Flags
    |--------------------------------------------------------------------------
    |
    | Controls which savings products are available. Allows staged rollout.
    |
    */
    'feature_flags' => [
        'blocflex_enabled'  => true,
        'bloclock_enabled'  => true,
        'blocgoal_enabled'  => true,
        'blocround_enabled' => true,
    ],

];
