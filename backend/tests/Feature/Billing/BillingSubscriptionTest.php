<?php

namespace Tests\Feature\Billing;

use App\Services\Billing\BillingCatalog;
use App\Services\Billing\BillingService;
use App\Services\Billing\Gateways\BillingGateway;
use App\Services\Billing\Gateways\StripeGateway;
use App\Services\Billing\SubscriptionSynchronizer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Mockery;
use Symfony\Component\HttpKernel\Exception\HttpException;

class BillingSubscriptionTest extends BillingTestCase
{
    private function configure(): void
    {
        config([
            'billing.stripe.secret' => 'sk_test_example',

            'billing.prices.starter.stripe.external_id' => 'price_test_starter',
        ]);
    }

    private function gateway()
    {
        $gateway = Mockery::mock(BillingGateway::class);

        $this->app->instance(StripeGateway::class, $gateway);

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
                'checkout_reference' => 'cs_test_123',
                'subscription_reference' => null,
                'url' => 'https://checkout.stripe.com/c/pay/test',
            ]);

        $billing = app(BillingService::class);

        $key = (string) Str::uuid();

        $first = $billing->checkout(
            $org, 'starter', 'stripe', $key
        );

        $second = $billing->checkout(
            $org, 'starter', 'stripe', $key
        );

        $this->assertSame($first['id'], $second['id']);

        $this->assertSame('pending', $first['status']);
        $this->assertFalse($first['replayed']);
        $this->assertTrue($second['replayed']);
        $this->assertSame($first['checkout_url'], $second['checkout_url']);
    }

    public function test_a_key_cannot_be_used_for_another_checkout(): void
    {
        [, $org] = $this->organization();

        $this->configure();

        $this->gateway()
            ->shouldReceive('create')
            ->once()
            ->andReturn([
                'checkout_reference' => 'cs_test_123',
                'subscription_reference' => null,
                'url' => 'https://checkout.stripe.com/c/pay/test',
            ]);

        $billing = app(BillingService::class);
        $key = (string) Str::uuid();

        $billing->checkout($org, 'starter', 'stripe', $key);

        foreach ([
            ['professional', 'stripe'],
            ['starter', 'razorpay'],
        ] as [$plan, $provider]) {
            try {
                $billing->checkout($org, $plan, $provider, $key);
                $this->fail("The key was accepted for {$plan} with {$provider}.");
            } catch (HttpException $exception) {
                $this->assertSame(409, $exception->getStatusCode());
                $this->assertSame(
                    'Idempotency key conflicts with an earlier request.',
                    $exception->getMessage()
                );
            }
        }

        // The first one stays as it was.
        $row = DB::table('billing_subscriptions')->sole();
        $this->assertSame('starter', $row->plan_code);
        $this->assertSame('stripe', $row->provider);
        $this->assertSame('pending', $row->status);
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

        $this->assertSame('unknown', $row['status']);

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
                'checkout_reference' => 'cs_test_123',
                'subscription_reference' => null,
                'url' => 'https://checkout.stripe.com/c/pay/test',
            ]);

        $row = app(BillingService::class)->checkout(
            $org,
            'starter',
            'stripe',
            (string) Str::uuid()
        );

        $gateway->shouldReceive('inspect')
            ->times(3)
            ->andReturn([
                'subscription_reference' => 'sub_test_123',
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
                        'amount_paid_minor' => 9900,
                        'period_start' => now()->timestamp,
                        'period_end' => now()->addMonth()->timestamp,
                        'hosted_url' => 'https://invoice.stripe.com/test',
                    ],
                ],
            ]);

        app(SubscriptionSynchronizer::class)->sync($row['id']);

        $this->assertDatabaseHas(
            'billing_subscriptions',
            [
                'id' => $row['id'],
                'status' => 'active',
                'subscription_reference' => 'sub_test_123',
            ]
        );

        $this->assertDatabaseHas('billing_invoices', [
            'organization_id' => $org,
            'external_id' => 'in_test_123',
            'status' => 'paid',
            'amount_paid_minor' => 9900,
            'is_test' => true,
        ]);

        $number = DB::table('billing_invoices')->value('id');

        // The next sync, after a change to live keys, keeps the mark.
        config(['billing.stripe.secret' => 'sk_live_example']);
        DB::table('billing_subscriptions')->update(['next_sync_at' => null]);
        app(SubscriptionSynchronizer::class)->sync($row['id']);

        $this->assertDatabaseHas('billing_invoices', [
            'id' => $number,
            'is_test' => true,
        ]);

        // An invoice first seen with live keys is a real one.
        DB::table('billing_invoices')->delete();
        DB::table('billing_subscriptions')->update(['next_sync_at' => null]);
        app(SubscriptionSynchronizer::class)->sync($row['id']);

        // Numbers go up and are never used again.
        $this->assertDatabaseHas('billing_invoices', [
            'id' => $number + 1,
            'is_test' => false,
        ]);
    }

    public function test_razorpay_keys_show_the_mode(): void
    {
        config(['billing.razorpay.key_id' => 'rzp_test_1']);
        $this->assertTrue(BillingCatalog::inTestMode('razorpay'));

        config(['billing.razorpay.key_id' => 'rzp_live_1']);
        $this->assertFalse(BillingCatalog::inTestMode('razorpay'));
    }
}
