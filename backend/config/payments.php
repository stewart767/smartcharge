<?php

return [
    'environment' => env('PAYMENTS_ENV', 'sandbox'),
    'payment_expiry_minutes' => (int) env('PAYMENTS_EXPIRY_MINUTES', 15),

    'providers' => [
        'mpesa' => [
            'enabled' => true,
            'base_url' => env('MPESA_BASE_URL', 'https://openapi.m-pesa.com/sandbox'),
            'api_key' => env('MPESA_API_KEY', ''),
            'public_key' => env('MPESA_PUBLIC_KEY', ''),
            'service_provider_code' => env('MPESA_SP_CODE', ''),
            'webhook_secret' => env('MPESA_WEBHOOK_SECRET', ''),
        ],
        'mixx' => [
            'enabled' => true,
            'base_url' => env('MIXX_BASE_URL', 'https://sandbox.mixx.co.tz'),
            'client_id' => env('MIXX_CLIENT_ID', ''),
            'client_secret' => env('MIXX_CLIENT_SECRET', ''),
            'biller_code' => env('MIXX_BILLER_CODE', ''),
            'webhook_secret' => env('MIXX_WEBHOOK_SECRET', ''),
        ],
        'airtel' => [
            'enabled' => true,
            'base_url' => env('AIRTEL_BASE_URL', 'https://openapiuat.airtel.africa'),
            'client_id' => env('AIRTEL_CLIENT_ID', ''),
            'client_secret' => env('AIRTEL_CLIENT_SECRET', ''),
            'webhook_secret' => env('AIRTEL_WEBHOOK_SECRET', ''),
        ],
    ],
];
