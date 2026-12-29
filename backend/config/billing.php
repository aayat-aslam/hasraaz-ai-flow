<?php

return [

    'trial_days' => (int) env('BILLING_TRIAL_DAYS', 14),

    'frontend_url' => env(
        'BILLING_FRONTEND_URL',
        'http://localhost:5173'
    ),

    'reverify_minutes' => (int) env(
        'BILLING_REVERIFY_MINUTES',
        60
    ),

    // Printed on the invoices. Empty ones are left out.
    'seller' => [
        'name' => env('BILLING_SELLER_NAME', 'Hasraaz AI Flow'),
        'address' => env('BILLING_SELLER_ADDRESS'),
        'email' => env('BILLING_SELLER_EMAIL'),
        'tax_id' => env('BILLING_SELLER_TAX_ID'),
    ],

    'stripe' => [
        'secret' => env('STRIPE_SECRET'),

        'webhook_secret' => env(
            'STRIPE_WEBHOOK_SECRET'
        ),

        'api_version' => '2025-03-31.basil',
    ],

    'razorpay' => [
        'key_id' => env('RAZORPAY_KEY_ID'),

        'key_secret' => env('RAZORPAY_KEY_SECRET'),

        'webhook_secret' => env(
            'RAZORPAY_WEBHOOK_SECRET'
        ),

        'total_count' => (int) env(
            'RAZORPAY_TOTAL_COUNT',
            12
        ),
    ],

    // Amounts are in the smallest unit, so 9900 is 99.00 INR. They must equal
    // the amounts of the plans at Stripe and Razorpay.
    'prices' => [

        'starter' => [

            'stripe' => [
                'external_id' => env(
                    'STRIPE_STARTER_PRICE_ID'
                ),

                'currency' => 'INR',
                'amount_minor' => 9900,
            ],

            'razorpay' => [
                'external_id' => env(
                    'RAZORPAY_STARTER_PLAN_ID'
                ),

                'currency' => 'INR',
                'amount_minor' => 9900,
            ],
        ],

        'professional' => [

            'stripe' => [
                'external_id' => env(
                    'STRIPE_PRO_PRICE_ID'
                ),

                'currency' => 'INR',
                'amount_minor' => 29900,
            ],

            'razorpay' => [
                'external_id' => env(
                    'RAZORPAY_PRO_PLAN_ID'
                ),

                'currency' => 'INR',
                'amount_minor' => 29900,
            ],
        ],

        'business' => [
            'stripe' => [
                'external_id' => env(
                    'STRIPE_BUSINESS_PRICE_ID'
                ),
                'currency' => 'INR',
                'amount_minor' => 79900,
            ],

            'razorpay' => [
                'external_id' => env(
                    'RAZORPAY_BUSINESS_PLAN_ID'
                ),
                'currency' => 'INR',
                'amount_minor' => 79900,
            ],
        ],
    ],
];
