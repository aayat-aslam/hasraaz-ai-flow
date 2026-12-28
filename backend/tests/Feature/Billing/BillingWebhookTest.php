<?php

namespace Tests\Feature\Billing;

class BillingWebhookTest extends BillingTestCase
{
    public function test_invalid_razorpay_signature_is_rejected(): void
    {
        config([
            'billing.razorpay.webhook_secret' => 'test-secret',
        ]);

        $this->postJson(
            '/api/v1/webhooks/billing/razorpay',
            ['event' => 'subscription.charged'],
            [
                'X-Razorpay-Signature' => 'invalid',
                'X-Razorpay-Event-Id' => 'event-1',
            ]
        )->assertStatus(400);

        $this->assertDatabaseCount(
            'billing_webhook_events',
            0
        );
    }

    public function test_razorpay_webhook_is_deduplicated(): void
    {
        config([
            'billing.razorpay.webhook_secret' => 'test-secret',
        ]);

        $raw = json_encode([
            'event' => 'subscription.charged',
        ], JSON_THROW_ON_ERROR);

        $signature = hash_hmac(
            'sha256',
            $raw,
            'test-secret'
        );

        for ($i = 0; $i < 2; $i++) {
            $this->call(
                'POST',
                '/api/v1/webhooks/billing/razorpay',
                [],
                [],
                [],
                [
                    'CONTENT_TYPE' => 'application/json',

                    'HTTP_X_RAZORPAY_SIGNATURE' => $signature,

                    'HTTP_X_RAZORPAY_EVENT_ID' => 'event-unique',
                ],
                $raw
            )->assertOk();
        }

        $this->assertDatabaseCount(
            'billing_webhook_events',
            1
        );
    }

    public function test_valid_stripe_signature_is_accepted(): void
    {
        config([
            'billing.stripe.webhook_secret' => 'whsec_test_secret',

            'billing.stripe.live_mode' => false,
        ]);

        $raw = json_encode([
            'id' => 'evt_test_123',
            'object' => 'event',
            'type' => 'checkout.session.completed',
            'livemode' => false,
            'data' => [
                'object' => [
                    'id' => 'cs_test_123',
                    'object' => 'checkout.session',
                ],
            ],
        ], JSON_THROW_ON_ERROR);

        $timestamp = time();

        $signature = hash_hmac(
            'sha256',
            $timestamp.'.'.$raw,
            'whsec_test_secret'
        );

        $this->call(
            'POST',
            '/api/v1/webhooks/billing/stripe',
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',

                'HTTP_STRIPE_SIGNATURE' => "t={$timestamp},v1={$signature}",
            ],
            $raw
        )->assertOk();

        $this->assertDatabaseHas(
            'billing_webhook_events',
            [
                'provider' => 'stripe',
                'event_id' => 'evt_test_123',
            ]
        );
    }
}
