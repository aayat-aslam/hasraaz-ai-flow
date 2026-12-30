<?php

namespace Tests\Feature\Billing;

use App\Services\Billing\Gateways\RazorpayGateway;
use App\Services\Billing\Gateways\StripeGateway;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class BillingGatewayTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();

        config([
            'billing.stripe.secret' => 'sk_test_example',

            'billing.razorpay.key_id' => 'rzp_test_example',

            'billing.razorpay.key_secret' => 'test-secret',
        ]);
    }

    public function test_stripe_checkout_is_hosted(): void
    {
        Http::fake([
            'https://api.stripe.com/v1/prices/*' => Http::response([
                'id' => 'price_test',

                'active' => true,

                'currency' => 'inr',

                'unit_amount' => 99900,

                'recurring' => [
                    'interval' => 'month',
                    'interval_count' => 1,
                ],
            ]),

            'https://api.stripe.com/v1/checkout/sessions' => Http::response([
                'id' => 'cs_test123',

                'url' => 'https://checkout.stripe.com/c/pay/test',
            ]),
        ]);

        $result = app(StripeGateway::class)->create(
            (object) [
                'id' => 'billing-test',

                'price_reference' => 'price_test',

                'currency' => 'INR',

                'amount_minor' => 99900,
            ]
        );

        $this->assertSame(
            'cs_test123',
            $result['checkout_reference']
        );

        Http::assertSentCount(2);
    }

    public function test_razorpay_checkout_is_hosted(): void
    {
        Http::fake([
            'https://api.razorpay.com/v1/plans/*' => Http::response([
                'id' => 'plan_test',

                'period' => 'monthly',

                'interval' => 1,

                'item' => [
                    'amount' => 99900,
                    'currency' => 'INR',
                ],
            ]),

            'https://api.razorpay.com/v1/subscriptions' => Http::response([
                'id' => 'sub_test123',

                'short_url' => 'https://rzp.io/i/test',
            ]),
        ]);

        $result = app(RazorpayGateway::class)->create(
            (object) [
                'id' => 'billing-test',

                'price_reference' => 'plan_test',

                'currency' => 'INR',

                'amount_minor' => 99900,
            ]
        );

        $this->assertSame(
            'sub_test123',
            $result['subscription_reference']
        );

        Http::assertSentCount(2);
    }

    public function test_unverified_stripe_payment_does_not_activate(): void
    {
        Http::fake([
            'https://api.stripe.com/v1/subscriptions/*' => Http::response([
                'id' => 'sub_test',

                'status' => 'active',

                'metadata' => [
                    'billing_id' => 'billing-test',
                ],

                'items' => [
                    'data' => [[
                        'quantity' => 1,

                        'current_period_start' => now()->subDay()->timestamp,

                        'current_period_end' => now()->addMonth()->timestamp,

                        'price' => [
                            'id' => 'price_test',

                            'currency' => 'inr',

                            'unit_amount' => 99900,
                        ],
                    ]],
                ],
            ]),

            'https://api.stripe.com/v1/invoices*' => Http::response([
                'data' => [],
            ]),
        ]);

        $result = app(StripeGateway::class)->inspect(
            (object) [
                'id' => 'billing-test',

                'subscription_reference' => 'sub_test',

                'price_reference' => 'price_test',

                'currency' => 'INR',

                'amount_minor' => 99900,
            ]
        );

        $this->assertSame(
            'past_due',
            $result['status']
        );

        $this->assertNull(
            $result['paid_until']
        );
    }

    public function test_a_stripe_checkout_or_subscription_of_another_is_rejected(): void
    {
        $ours = [
            'id' => 'billing-test',
            'checkout_reference' => 'cs_test',
            'subscription_reference' => null,
            'price_reference' => 'price_test',
            'currency' => 'INR',
            'amount_minor' => 99900,
        ];

        Http::fake([
            'https://api.stripe.com/v1/checkout/sessions/*' => Http::response([
                'id' => 'cs_test',
                'mode' => 'subscription',
                'client_reference_id' => 'billing-other',
                'metadata' => ['billing_id' => 'billing-other'],
                'subscription' => 'sub_test',
            ]),

            // Right in every way but whose it is.
            'https://api.stripe.com/v1/subscriptions/*' => Http::response([
                'id' => 'sub_test',
                'status' => 'active',
                'metadata' => ['billing_id' => 'billing-other'],
                'items' => ['data' => [[
                    'quantity' => 1,
                    'current_period_start' => now()->subDay()->timestamp,
                    'current_period_end' => now()->addMonth()->timestamp,
                    'price' => [
                        'id' => 'price_test',
                        'currency' => 'inr',
                        'unit_amount' => 99900,
                    ],
                ]]],
            ]),
        ]);

        foreach ([null, 'sub_test'] as $reference) {
            try {
                app(StripeGateway::class)->inspect(
                    (object) [...$ours, 'subscription_reference' => $reference]
                );
                $accepted = true;
            } catch (\RuntimeException) {
                $accepted = false;
            }

            $this->assertFalse($accepted);
        }

        // Refused right away: neither went on to ask for the invoices.
        Http::assertSentCount(2);
    }

    public function test_untrusted_checkout_url_is_rejected(): void
    {
        Http::fake([
            'https://api.stripe.com/v1/prices/*' => Http::response([
                'id' => 'price_test',

                'active' => true,

                'currency' => 'inr',

                'unit_amount' => 99900,

                'recurring' => [
                    'interval' => 'month',
                    'interval_count' => 1,
                ],
            ]),

            'https://api.stripe.com/v1/checkout/sessions' => Http::response([
                'id' => 'cs_test',

                'url' => 'https://untrusted.example/pay',
            ]),
        ]);

        $this->expectException(
            \RuntimeException::class
        );

        app(StripeGateway::class)->create(
            (object) [
                'id' => 'billing-test',

                'price_reference' => 'price_test',

                'currency' => 'INR',

                'amount_minor' => 99900,
            ]
        );
    }
}
