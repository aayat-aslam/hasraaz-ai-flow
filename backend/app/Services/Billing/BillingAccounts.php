<?php

namespace App\Services\Billing;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use LogicException;

final class BillingAccounts
{
    public function initialize(string $organizationId): void
    {
        $accounts = DB::table('organization_billing')
            ->where('organization_id', $organizationId);

        if ($accounts->exists()) {
            return;
        }

        $organization = DB::table('organizations')
            ->where('id', $organizationId)
            ->first();

        abort_unless($organization, 404);

        $createdAt = CarbonImmutable::parse(
            $organization->created_at
        )->utc();

        DB::table('organization_billing')->insertOrIgnore([
            'organization_id' => $organizationId,
            'trial_started_at' => $createdAt,
            // Without a trial it is over as soon as it starts.
            'trial_ends_at' => $this->hadTrial($organization)
                ? $createdAt
                : $createdAt->addDays(config('billing.trial_days')),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /** One trial per owner, or new organizations would never have to pay. */
    private function hadTrial(object $organization): bool
    {
        return DB::table('organization_billing')
            ->join(
                'organizations',
                'organizations.id',
                '=',
                'organization_billing.organization_id'
            )
            ->where('organizations.owner_id', $organization->owner_id)
            ->where('organizations.id', '!=', $organization->id)
            ->whereColumn('trial_ends_at', '>', 'trial_started_at')
            ->exists();
    }

    public function lock(string $organizationId): object
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException(
                'Billing account lock requires a transaction.'
            );
        }

        $this->initialize($organizationId);

        return DB::table('organization_billing')
            ->where('organization_id', $organizationId)
            ->lockForUpdate()
            ->firstOrFail();
    }

    public function currentSubscription(
        string $organizationId
    ): ?object {
        return DB::table('billing_subscriptions')
            ->where('organization_id', $organizationId)
            ->where('is_open', true)
            ->first();
    }
}
