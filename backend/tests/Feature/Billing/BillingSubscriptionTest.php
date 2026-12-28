<?php

namespace Tests\Feature\Billing;

use App\Contracts\Billing\BillingGateway;
use App\Services\Billing\BillingGatewayRegistry;
use App\Services\Billing\BillingReconciler;
use App\Services\Billing\BillingService;
use Illuminate\Support\Str;
use Mockery;
use Symfony\Component\HttpKernel\Exception\HttpException;

class BillingSubscriptionTest extends BillingTestCase
{
    private function configure(): void
    {
        config([
            'billing.stripe.enabled' => true,

            'billing.prices.starter.stripe' => 'price_test_starter',
        ]);
    }

    private function gateway()
    {
        $gateway = Mockery::mock(BillingGateway::class);

        $registry = Mockery::mock(
            BillingGatewayRegistry::class
        );

        $registry->shouldReceive('resolve')
            ->with('stripe')
            ->andReturn($gateway);

        $this->app->instance(
            BillingGatewayRegistry::class,
            $registry
        );

        return $gateway;
    }

    public function test_checkout_replay_does_not_create_twice(): void
    {
        [, $org] = $this->organization();

        $this->configure();

        $this->gateway()
            ->shouldReceive('create')
            ->once()
            ->andReturn([
                'checkout_ref' => 'cs_test_123',
                'subscription_ref' => null,
                'checkout_url' => 'https://checkout.stripe.com/c/pay/test',
            ]);

        $billing = app(BillingService::class);

        $key = (string) Str::uuid();

        $first = $billing->checkout(
            $org, 'starter', 'stripe', $key
        );

        $second = $billing->checkout(
            $org, 'starter', 'stripe', $key
        );

        $this->assertSame($first->id, $second->id);

        $this->assertSame('pending', $first->status);
    }

    public function test_ambiguous_checkout_blocks_second_purchase(): void
    {
        [, $org] = $this->organization();

        $this->configure();

        $this->gateway()
            ->shouldReceive('create')
            ->once()
            ->andThrow(new \RuntimeException('Timeout'));

        $billing = app(BillingService::class);

        $row = $billing->checkout(
            $org,
            'starter',
            'stripe',
            (string) Str::uuid()
        );

        $this->assertSame('unknown', $row->status);

        $this->expectException(
            HttpException::class
        );

        $billing->checkout(
            $org,
            'starter',
            'stripe',
            (string) Str::uuid()
        );
    }

    public function test_verified_paid_subscription_activates(): void
    {
        [, $org] = $this->organization();

        $this->configure();

        $gateway = $this->gateway();

        $gateway->shouldReceive('create')
            ->once()
            ->andReturn([
                'checkout_ref' => 'cs_test_123',
                'subscription_ref' => null,
                'checkout_url' => 'https://checkout.stripe.com/c/pay/test',
            ]);

        $row = app(BillingService::class)->checkout(
            $org,
            'starter',
            'stripe',
            (string) Str::uuid()
        );

        $gateway->shouldReceive('inspect')
            ->once()
            ->andReturn([
                'subscription_ref' => 'sub_test_123',
                'provider_status' => 'active',
                'status' => 'active',
                'paid_until' => now()->addMonth()->timestamp,
                'checkout_url' => null,

                'invoices' => [
                    [
                        'external_id' => 'in_test_123',
                        'number' => 'INV-001',
                        'status' => 'paid',
                        'currency' => 'INR',
                        'amount_paid_minor' => 99900,
                        'period_start' => now()->timestamp,
                        'period_end' => now()->addMonth()->timestamp,
                        'hosted_url' => 'https://invoice.stripe.com/test',
                    ],
                ],
            ]);

        app(BillingReconciler::class)->sync($row->id);

        $this->assertDatabaseHas(
            'billing_subscriptions',
            [
                'id' => $row->id,
                'status' => 'active',
                'subscription_ref' => 'sub_test_123',
            ]
        );

        $this->assertDatabaseHas('billing_invoices', [
            'organization_id' => $org,
            'external_id' => 'in_test_123',
            'status' => 'paid',
            'amount_paid_minor' => 99900,
        ]);
    }
}
