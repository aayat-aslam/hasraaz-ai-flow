<?php

return [

    'frontend_url' => env(
        'BILLING_FRONTEND_URL',
        'http://localhost:5173'
    ),

    // Printed on the invoices. Empty ones are left out.
    'seller' => [
        'name' => env('BILLING_SELLER_NAME', 'Hasraaz AI Flow'),
        'address' => env('BILLING_SELLER_ADDRESS'),
        'email' => env('BILLING_SELLER_EMAIL'),
        'tax_id' => env('BILLING_SELLER_TAX_ID'),
    ],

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

    // Amounts are in the smallest unit, so 9900 is 99.00 INR.
    'prices' => [

        'starter' => [
            'currency' => 'INR',
            'amount_minor' => 9900,

            'stripe' => env('STRIPE_STARTER_PRICE_ID'),
            'razorpay' => env('RAZORPAY_STARTER_PLAN_ID'),
        ],

        'pro' => [
            'currency' => 'INR',
            'amount_minor' => 29900,

            'stripe' => env('STRIPE_PRO_PRICE_ID'),
            'razorpay' => env('RAZORPAY_PRO_PLAN_ID'),
        ],

        'business' => [
            'currency' => 'INR',
            'amount_minor' => 79900,

            'stripe' => env('STRIPE_BUSINESS_PRICE_ID'),
            'razorpay' => env('RAZORPAY_BUSINESS_PLAN_ID'),
        ],
    ],
];
