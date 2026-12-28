<?php

namespace App\Services\Billing;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class BillingService
{
    private const FAILED = 'The checkout could not be started. Please try again.';

    public function __construct(
        private readonly BillingAccounts $accounts,
        private readonly BillingCatalog $catalog,
        private readonly BillingGatewayRegistry $gateways
    ) {}

    public function checkout(
        string $org,
        string $plan,
        string $provider,
        string $idempotencyKey
    ): object {
        $result = DB::transaction(function () use (
            $org,
            $plan,
            $provider,
            $idempotencyKey
        ) {
            $this->accounts->lock($org);

            $existing = DB::table('billing_subscriptions')
                ->where('organization_id', $org)
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            if ($existing) {
                abort_if(
                    $existing->plan_code !== $plan
                    || $existing->provider !== $provider,
                    409,
                    'Idempotency key was used for another checkout.'
                );

                return [
                    'row' => $existing,
                    'created' => false,
                ];
            }

            abort_if(
                $this->accounts->currentSubscription($org),
                409,
                'An open subscription already exists.'
            );

            $price = $this->catalog->price($plan, $provider);

            $id = (string) Str::uuid();

            DB::table('billing_subscriptions')->insert([
                'id' => $id,
                'organization_id' => $org,
                ...$price,
                'idempotency_key' => $idempotencyKey,
                'status' => 'creating',
                'is_open' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return [
                'row' => DB::table('billing_subscriptions')
                    ->where('id', $id)
                    ->first(),
                'created' => true,
            ];
        });

        $row = $result['row'];

        if (! $result['created']) {
            abort_if($row->status === 'failed', 502, self::FAILED);

            return $row;
        }

        try {
            // Never hold a PostgreSQL transaction open
            // during an external payment request.
            $remote = $this->gateways
                ->resolve($provider)
                ->create($row);

            DB::transaction(function () use ($org, $row, $remote) {
                $this->accounts->lock($org);

                DB::table('billing_subscriptions')
                    ->where('id', $row->id)
                    ->whereIn('status', ['creating', 'unknown'])
                    ->whereNull('checkout_ref')
                    ->whereNull('subscription_ref')
                    ->update([
                        'checkout_ref' => $remote['checkout_ref'],

                        'subscription_ref' => $remote['subscription_ref'],

                        'checkout_url' => $remote['checkout_url']
                                ? Crypt::encryptString(
                                    $remote['checkout_url']
                                )
                                : null,

                        'status' => 'pending',
                        'next_sync_at' => now(),
                        'updated_at' => now(),
                    ]);
            });
        } catch (CheckoutRejected $e) {
            // Closed, or it would block every other checkout.
            DB::table('billing_subscriptions')
                ->where('id', $row->id)
                ->whereIn('status', ['creating', 'unknown'])
                ->whereNull('checkout_ref')
                ->whereNull('subscription_ref')
                ->update([
                    'status' => 'failed',
                    'is_open' => false,
                    'updated_at' => now(),
                ]);

            Log::error('Billing checkout failed', [
                'billing_id' => $row->id,
                'provider' => $provider,
                'reason' => $e->getMessage(),
            ]);

            abort(502, self::FAILED);
        } catch (Throwable $e) {
            DB::table('billing_subscriptions')
                ->where('id', $row->id)
                ->where('status', 'creating')
                ->update([
                    'status' => 'unknown',
                    'updated_at' => now(),
                ]);

            Log::warning('Billing checkout needs reconciliation', [
                'billing_id' => $row->id,
                'provider' => $provider,
                'exception' => $e::class,
            ]);
        }

        return DB::table('billing_subscriptions')
            ->where('id', $row->id)
            ->first();
    }

    public function cancel(string $org): void
    {
        DB::transaction(function () use ($org) {
            $this->accounts->lock($org);

            $subscription = DB::table('billing_subscriptions')
                ->where('organization_id', $org)
                ->where('is_open', true)
                ->lockForUpdate()
                ->first();

            abort_unless(
                $subscription
                && $subscription->subscription_ref
                && in_array(
                    $subscription->status,
                    ['active', 'past_due'],
                    true
                ),
                409,
                'No cancellable subscription exists.'
            );

            if ($subscription->cancel_state !== 'none') {
                return;
            }

            DB::table('billing_subscriptions')
                ->where('id', $subscription->id)
                ->update([
                    'cancel_state' => 'requested',
                    'next_sync_at' => now(),

                    'sync_version' => DB::raw(
                        'sync_version + 1'
                    ),

                    'updated_at' => now(),
                ]);
        });
    }

    public function serialize(
        ?object $subscription,
        bool $includeCheckout = false
    ): ?array {
        if (! $subscription) {
            return null;
        }

        return [
            'id' => $subscription->id,
            'plan_code' => $subscription->plan_code,
            'provider' => $subscription->provider,
            'status' => $subscription->status,
            'provider_status' => $subscription->provider_status,

            'currency' => $subscription->currency,
            'amount_minor' => $subscription->amount_minor,

            'paid_until' => $subscription->paid_until,
            'cancel_state' => $subscription->cancel_state,

            'checkout_url' => $includeCheckout
                && $subscription->checkout_url
                && $subscription->status === 'pending'
                    ? Crypt::decryptString(
                        $subscription->checkout_url
                    )
                    : null,
        ];
    }
}
