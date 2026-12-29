<?php

namespace Tests\Feature\Billing;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class BillingWebhookTest extends TestCase
{
    use RefreshDatabase;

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
                'X-Razorpay-Event-Id' => 'event_invalid',
            ]
        )->assertStatus(400);

        $this->assertDatabaseCount(
            'billing_webhook_events',
            0
        );
    }

    public function test_valid_razorpay_event_is_deduplicated(): void
    {
        config([
            'billing.razorpay.webhook_secret' => 'test-secret',
        ]);

        $body = json_encode([
            'event' => 'subscription.charged',

            'payload' => [
                'subscription' => [
                    'entity' => [
                        'id' => 'sub_test123',
                    ],
                ],
            ],
        ], JSON_THROW_ON_ERROR);

        $signature = hash_hmac(
            'sha256',
            $body,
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
                    'HTTP_X_RAZORPAY_EVENT_ID' => 'event_test123',
                ],
                $body
            )->assertOk();
        }

        $this->assertDatabaseCount(
            'billing_webhook_events',
            1
        );
    }

    public function test_invalid_stripe_signature_is_rejected(): void
    {
        config([
            'billing.stripe.webhook_secret' => 'whsec_test',
        ]);

        $this->postJson(
            '/api/v1/webhooks/billing/stripe',
            [
                'id' => 'evt_test123',
                'type' => 'invoice.paid',
            ],
            ['Stripe-Signature' => 'invalid']
        )->assertStatus(400);
    }

    public function test_valid_stripe_event_is_deduplicated(): void
    {
        $secret = 'whsec_test_secret';

        config([
            'billing.stripe.webhook_secret' => $secret,
        ]);

        $body = json_encode([
            'id' => 'evt_test123',
            'object' => 'event',
            'type' => 'checkout.session.completed',

            'data' => [
                'object' => [
                    'id' => 'cs_test123',
                ],
            ],
        ], JSON_THROW_ON_ERROR);

        $timestamp = time();

        $signature = hash_hmac(
            'sha256',
            $timestamp.'.'.$body,
            $secret
        );

        for ($i = 0; $i < 2; $i++) {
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
                $body
            )->assertOk();
        }

        $this->assertDatabaseCount(
            'billing_webhook_events',
            1
        );
    }

    public function test_billing_requires_authentication(): void
    {
        $this->getJson('/api/v1/billing')
            ->assertUnauthorized();
    }
}
