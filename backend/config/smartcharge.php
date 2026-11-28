<?php

return [
    'currency' => 'TZS',
    'display_timezone' => env('SMARTCHARGE_DISPLAY_TIMEZONE', 'Africa/Dar_es_Salaam'),

    'revenue_share' => [
        // Stored as decimal strings for exact BCMath / DECIMAL arithmetic
        'company_percentage' => env('SMARTCHARGE_COMPANY_SHARE', '42.00'),
        'agent_percentage' => env('SMARTCHARGE_AGENT_SHARE', '58.00'),
    ],

    'tariffs' => [
        'standard_direct_tzs_per_kwh' => '630.00',
        'premium_direct_tzs_per_kwh' => '926.00',
        'battery_swap_tzs_per_kwh' => '1071.00',
    ],

    'hardware' => [
        'default_agent_box_price_tzs' => '250000.00',
    ],

    'subscriptions' => [
        'default_monthly_fee_tzs' => '5000.00',
        'default_grace_period_days' => 7,
    ],

    'auth' => [
        'otp_ttl_minutes' => 10,
        'otp_length' => 6,
    ],
];
