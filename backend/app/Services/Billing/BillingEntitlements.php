<?php

namespace App\Services\Billing;

use Carbon\CarbonImmutable;

final class BillingEntitlements
{
    public function __construct(
        private BillingAccounts $accounts,
        private BillingCatalog $catalog,
    ) {}

    public function resolve(
        object $account,
        ?object $subscription
    ): array {
        $now = CarbonImmutable::now('UTC');

        if (
            $subscription
            && $subscription->status === 'active'
            && $subscription->paid_until
            && $subscription->last_verified_at
            && $now->lt(
                CarbonImmutable::parse(
                    $subscription->paid_until
                )
            )
            && $now->lt(
                CarbonImmutable::parse(
                    $subscription->last_verified_at
                )->addMinutes(
                    config('billing.reverify_minutes')
                )
            )
        ) {
            return [
                'status' => 'active',
                'plan' => $this->catalog->plan(
                    $subscription->plan_code
                ),
            ];
        }

        if (
            $now->lt(
                CarbonImmutable::parse(
                    $account->trial_ends_at
                )
            )
        ) {
            return [
                'status' => 'trialing',
                'plan' => $this->catalog->plan('trial'),
            ];
        }

        return [
            'status' => 'restricted',
            'plan' => null,
        ];
    }

    public function requirePlan(
        string $organizationId,
        object $account
    ): object {
        $subscription = $this->accounts
            ->currentSubscription($organizationId);

        $entitlement = $this->resolve(
            $account,
            $subscription
        );

        abort_unless(
            $entitlement['plan'],
            402,
            'An active subscription is required.'
        );

        return $entitlement['plan'];
    }
}
