<?php

namespace App\Services\Billing;

use App\Models\Organization;
use App\Services\Billing\Gateways\CheckoutRejected;
use App\Services\Billing\Gateways\GatewayRegistry;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

final class BillingService
{
    private const FAILED = 'The checkout could not be started. Please try again.';

    public function __construct(
        private BillingAccounts $accounts,
        private BillingCatalog $catalog,
        private BillingEntitlements $entitlements,
        private BillingUsage $usage,
        private GatewayRegistry $gateways,
    ) {}

    public function checkout(
        string $organizationId,
        string $plan,
        string $provider,
        string $idempotencyKey
    ): array {
        $reservation = DB::transaction(function () use (
            $organizationId,
            $plan,
            $provider,
            $idempotencyKey
        ) {
            $this->accounts->lock($organizationId);

            $existing = DB::table('billing_subscriptions')
                ->where('organization_id', $organizationId)
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            if ($existing) {
                abort_if(
                    $existing->plan_code !== $plan
                    || $existing->provider !== $provider,
                    409,
                    'Idempotency key conflicts with an earlier request.'
                );

                return [
                    'subscription' => $existing,
                    'replayed' => true,
                ];
            }

            abort_if(
                $this->accounts->currentSubscription(
                    $organizationId
                ) !== null,
                409,
                'An open subscription or checkout already exists.'
            );

            $price = $this->catalog->price(
                $plan,
                $provider
            );

            $id = (string) Str::uuid();

            DB::table('billing_subscriptions')->insert([
                'id' => $id,

                'organization_id' => $organizationId,

                'plan_code' => $plan,

                'provider' => $provider,

                'idempotency_key' => $idempotencyKey,

                'price_reference' => $price['external_id'],

                'currency' => $price['currency'],

                'amount_minor' => $price['amount_minor'],

                'status' => 'creating',

                'is_open' => true,

                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return [
                'subscription' => DB::table(
                    'billing_subscriptions'
                )->where('id', $id)->firstOrFail(),

                'replayed' => false,
            ];
        });

        $subscription = $reservation['subscription'];

        if ($reservation['replayed']) {
            abort_if($subscription->status === 'failed', 502, self::FAILED);

            return $this->checkoutResult(
                $subscription,
                true
            );
        }

        // Do not hold database locks during provider calls.
        try {
            $remote = $this->gateways
                ->resolve($provider)
                ->create($subscription);

            DB::transaction(function () use (
                $organizationId,
                $subscription,
                $remote
            ) {
                $this->accounts->lock($organizationId);

                DB::table('billing_subscriptions')
                    ->where('id', $subscription->id)
                    ->whereIn('status', [
                        'creating',
                        'unknown',
                    ])
                    // Someone may have recovered it meanwhile.
                    ->whereNull('checkout_reference')
                    ->whereNull('subscription_reference')
                    ->update([
                        'checkout_reference' => $remote['checkout_reference'],

                        'subscription_reference' => $remote['subscription_reference'],

                        'checkout_url' => Crypt::encryptString(
                            $remote['url']
                        ),

                        'status' => 'pending',

                        'next_sync_at' => now(),

                        'updated_at' => now(),
                    ]);
            });
        } catch (CheckoutRejected $exception) {
            // Closed, or it would block every other checkout.
            DB::table('billing_subscriptions')
                ->where('id', $subscription->id)
                ->whereIn('status', ['creating', 'unknown'])
                ->whereNull('checkout_reference')
                ->whereNull('subscription_reference')
                ->update([
                    'status' => 'failed',
                    'is_open' => false,
                    'updated_at' => now(),
                ]);

            Log::error('Billing checkout failed.', [
                'billing_id' => $subscription->id,
                'provider' => $provider,
                'reason' => $exception->getMessage(),
            ]);

            abort(502, self::FAILED);
        } catch (Throwable $exception) {
            // Never blindly recreate an ambiguous remote subscription.
            DB::table('billing_subscriptions')
                ->where('id', $subscription->id)
                ->where('status', 'creating')
                ->update([
                    'status' => 'unknown',
                    'updated_at' => now(),
                ]);

            Log::warning('Billing checkout requires reconciliation.', [
                'billing_id' => $subscription->id,
                'provider' => $provider,
                'exception_type' => $exception::class,
            ]);
        }

        $subscription = DB::table('billing_subscriptions')
            ->where('id', $subscription->id)
            ->firstOrFail();

        return $this->checkoutResult(
            $subscription,
            false
        );
    }

    private function checkoutResult(
        object $subscription,
        bool $replayed
    ): array {
        return [
            'id' => $subscription->id,

            'status' => $subscription->status,

            'provider' => $subscription->provider,

            'replayed' => $replayed,

            'checkout_url' => $subscription->status === 'pending'
                && $subscription->checkout_url
                    ? Crypt::decryptString(
                        $subscription->checkout_url
                    )
                    : null,
        ];
    }

    public function requestCancellation(
        string $organizationId
    ): void {
        DB::transaction(function () use ($organizationId) {
            $this->accounts->lock($organizationId);

            $subscription = DB::table('billing_subscriptions')
                ->where('organization_id', $organizationId)
                ->where('is_open', true)
                ->lockForUpdate()
                ->first();

            abort_unless(
                $subscription
                && $subscription->subscription_reference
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

                    'sync_version' => DB::raw(
                        'sync_version + 1'
                    ),

                    'next_sync_at' => now(),

                    'updated_at' => now(),
                ]);
        });
    }

    public function summary(
        string $organizationId,
        bool $canManage
    ): array {
        return DB::transaction(function () use (
            $organizationId,
            $canManage
        ) {
            $account = $this->accounts->lock(
                $organizationId
            );

            $subscription = $this->accounts
                ->currentSubscription($organizationId);

            $entitlement = $this->entitlements->resolve(
                $account,
                $subscription
            );

            return [
                'entitlement_status' => $entitlement['status'],

                'trial_ends_at' => $account->trial_ends_at,

                'plan' => $entitlement['plan']
                    ? [
                        'code' => $entitlement['plan']->code,

                        'name' => $entitlement['plan']->name,

                        'execution_limit' => (int) $entitlement['plan']
                            ->execution_limit,

                        'ai_token_limit' => (int) $entitlement['plan']
                            ->ai_token_limit,

                        'ai_cost_limit_micros' => (int) $entitlement['plan']
                            ->ai_cost_limit_micros,
                    ]
                    : null,

                'subscription' => $subscription
                    ? [
                        'id' => $subscription->id,

                        'plan_code' => $subscription->plan_code,

                        'provider' => $subscription->provider,

                        'status' => $subscription->status,

                        'paid_until' => $subscription->paid_until,

                        'cancel_state' => $subscription->cancel_state,

                        'checkout_url' => $canManage
                            && $subscription->status === 'pending'
                            && $subscription->checkout_url
                                ? Crypt::decryptString(
                                    $subscription->checkout_url
                                )
                                : null,
                    ]
                    : null,

                'usage' => $this->usage->current(
                    $organizationId
                ),
            ];
        });
    }

    public function invoices(string $organizationId)
    {
        return $this->invoiceQuery($organizationId)
            ->orderByDesc('i.period_end')
            ->orderByDesc('i.created_at')
            ->orderByDesc('i.id')
            ->paginate(20)
            ->through($this->invoiceData(...));
    }

    /** Everything that is printed on one invoice. */
    public function invoice(
        Organization $organization,
        string $id
    ): array {
        $row = $this->invoiceQuery((string) $organization->id)
            ->join('billing_plans as p', 'p.code', '=', 's.plan_code')
            ->addSelect(['p.name as plan_name', 's.amount_minor'])
            ->where('i.id', $id)
            ->first();

        abort_unless($row, 404, 'Invoice not found.');

        return [
            ...$this->invoiceData($row),

            'plan_name' => $row->plan_name,

            // Taxes or discounts of the provider can change the amount.
            'total_minor' => $row->status === 'paid'
                ? (int) $row->amount_paid_minor
                : (int) $row->amount_minor,

            'issued_at' => $row->period_start ?? $row->created_at,

            'test' => (bool) $row->is_test,

            'seller' => config('billing.seller'),

            'customer' => [
                'organization' => $organization->name,
                'name' => $organization->owner?->name,
                'email' => $organization->owner?->email,
            ],
        ];
    }

    private function invoiceQuery(string $organizationId): Builder
    {
        return DB::table('billing_invoices as i')
            ->join(
                'billing_subscriptions as s',
                's.id',
                '=',
                'i.subscription_id'
            )
            ->where('s.organization_id', $organizationId)
            ->select('i.*');
    }

    private function invoiceData(object $invoice): array
    {
        return [
            'id' => $invoice->id,

            // The provider's own. Razorpay often gives no number, but an ID.
            'reference' => $invoice->number ?: $invoice->external_id,

            'provider' => $invoice->provider,
            'status' => $invoice->status,
            'currency' => $invoice->currency,
            'amount_paid_minor' => (int) $invoice->amount_paid_minor,
            'period_start' => $invoice->period_start,
            'period_end' => $invoice->period_end,

            'hosted_url' => $invoice->hosted_url
                ? Crypt::decryptString($invoice->hosted_url)
                : null,

            'created_at' => $invoice->created_at,
        ];
    }
}
