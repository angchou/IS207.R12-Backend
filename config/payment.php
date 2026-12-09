<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Currency Conversion Rate (USD -> VND for MoMo Wallet)
    |--------------------------------------------------------------------------
    */
    'usd_to_vnd_rate' => (int) env('PAYMENT_USD_TO_VND_RATE', 25000),

    /*
    |--------------------------------------------------------------------------
    | Zero-Amount Test Mode (0 VND for testing MoMo without real cost)
    |--------------------------------------------------------------------------
    */
    'zero_amount_test' => (bool) env('PAYMENT_ZERO_AMOUNT_TEST', true),

    /*
    |--------------------------------------------------------------------------
    | Demo Mode (Allows 1-click Instant Demo Payment on MoMo Wallet)
    |--------------------------------------------------------------------------
    */
    'allow_demo_payment' => (bool) env('PAYMENT_ALLOW_DEMO', true),

    /*
    |--------------------------------------------------------------------------
    | MoMo Wallet (AIO v2 API / Sandbox) Configuration
    |--------------------------------------------------------------------------
    */
    'momo' => [
        'endpoint' => env('MOMO_ENDPOINT', 'https://test-payment.momo.vn/v2/gateway/api/create'),
        'partner_code' => env('MOMO_PARTNER_CODE', ''),
        'access_key' => env('MOMO_ACCESS_KEY', ''),
        'secret_key' => env('MOMO_SECRET_KEY', ''),
        'request_type' => env('MOMO_REQUEST_TYPE', 'captureWallet'),
        'demo_phone' => env('MOMO_DEMO_PHONE', '0901234567'),
        'demo_owner' => env('MOMO_DEMO_OWNER', 'LOGICFOOD MOMO WALLET'),
    ],
];
