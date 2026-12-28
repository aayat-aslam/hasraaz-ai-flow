<?php

return [

    'frontend_url' => env(
        'BILLING_FRONTEND_URL',
        'http://localhost:5173'
    ),

    'trial_days' => 14,

    'verification_max_age_minutes' => 60,

    'stripe' => [
        'enabled' => env('BILLING_STRIPE_ENABLED', false),
        'secret' => env('STRIPE_SECRET_KEY'),
        'webhook_secret' => env('STRIPE_WEBHOOK_SECRET'),
        'live_mode' => env('STRIPE_LIVE_MODE', false),

        'api_version' => '2025-03-31.basil',
    ],

    'razorpay' => [
        'enabled' => env('BILLING_RAZORPAY_ENABLED', false),
        'key_id' => env('RAZORPAY_KEY_ID'),
        'key_secret' => env('RAZORPAY_KEY_SECRET'),
        'webhook_secret' => env('RAZORPAY_WEBHOOK_SECRET'),

        'total_count' => 120,
    ],

    // Amounts are in the smallest unit, so 99900 is 999.00 INR.
    'prices' => [

        'starter' => [
            'currency' => 'INR',
            'amount_minor' => 99900,

            'stripe' => env('STRIPE_STARTER_PRICE_ID'),
            'razorpay' => env('RAZORPAY_STARTER_PLAN_ID'),
        ],

        'pro' => [
            'currency' => 'INR',
            'amount_minor' => 299900,

            'stripe' => env('STRIPE_PRO_PRICE_ID'),
            'razorpay' => env('RAZORPAY_PRO_PLAN_ID'),
        ],

        'business' => [
            'currency' => 'INR',
            'amount_minor' => 799900,

            'stripe' => env('STRIPE_BUSINESS_PRICE_ID'),
            'razorpay' => env('RAZORPAY_BUSINESS_PLAN_ID'),
        ],
    ],
];
