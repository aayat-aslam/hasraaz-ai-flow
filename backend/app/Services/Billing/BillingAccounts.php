<?php

namespace App\Services\Billing;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use LogicException;

class BillingAccounts
{
    public function lock(string $organizationId): object
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException(
                'Billing account locking requires a transaction.'
            );
        }

        $organization = DB::table('organizations')
            ->where('id', $organizationId)
            ->first();

        abort_unless($organization, 404);

        $start = CarbonImmutable::parse(
            $organization->created_at
        )->utc();

        $account = fn () => DB::table('billing_accounts')
            ->where('organization_id', $organizationId)
            ->lockForUpdate()
            ->first();

        if ($existing = $account()) {
            return $existing;
        }

        DB::table('billing_accounts')->insertOrIgnore([
            'organization_id' => $organizationId,
            'trial_started_at' => $start,
            // Without a trial it is over as soon as it starts.
            'trial_ends_at' => $this->hadTrial($organization)
                ? $start
                : $start->addDays((int) config('billing.trial_days')),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $account();
    }

    /** One trial per owner, or new organizations would never have to pay. */
    private function hadTrial(object $organization): bool
    {
        return DB::table('billing_accounts')
            ->join(
                'organizations',
                'organizations.id',
                '=',
                'billing_accounts.organization_id'
            )
            ->where('organizations.owner_id', $organization->owner_id)
            ->where('organizations.id', '!=', $organization->id)
            ->whereColumn('trial_ends_at', '>', 'trial_started_at')
            ->exists();
    }

    public function currentSubscription(
        string $organizationId
    ): ?object {
        return DB::table('billing_subscriptions')
            ->where('organization_id', $organizationId)
            ->where('is_open', true)
            ->first();
    }

    public function entitlement(object $account): array
    {
        $subscription = $this->currentSubscription(
            $account->organization_id
        );

        if (
            $subscription
            && $subscription->status === 'active'
            && $subscription->paid_until
            && $subscription->last_verified_at
            && CarbonImmutable::parse(
                $subscription->paid_until
            )->isFuture()
            && CarbonImmutable::parse(
                $subscription->last_verified_at
            )->greaterThanOrEqualTo(
                now()->subMinutes(
                    config('billing.verification_max_age_minutes')
                )
            )
        ) {
            return [
                'status' => 'active',
                'plan' => app(BillingCatalog::class)
                    ->plan($subscription->plan_code),
                'expires_at' => $subscription->paid_until,
            ];
        }

        if (
            CarbonImmutable::parse(
                $account->trial_ends_at
            )->isFuture()
        ) {
            return [
                'status' => 'trialing',
                'plan' => app(BillingCatalog::class)->plan('trial'),
                'expires_at' => $account->trial_ends_at,
            ];
        }

        return [
            'status' => 'inactive',
            'plan' => null,
            'expires_at' => null,
        ];
    }

    public function requireEntitlement(object $account): object
    {
        $entitlement = $this->entitlement($account);

        abort_unless(
            $entitlement['plan'],
            402,
            'An active subscription is required.'
        );

        return $entitlement['plan'];
    }
}
