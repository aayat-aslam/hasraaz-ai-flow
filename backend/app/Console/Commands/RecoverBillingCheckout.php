<?php

namespace App\Console\Commands;

use App\Services\Billing\BillingAccounts;
use App\Services\Billing\BillingGatewayRegistry;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

class RecoverBillingCheckout extends Command
{
    protected $signature =
        'billing:recover {billingId} {remoteId}';

    protected $description =
        'Verify and recover an ambiguous provider checkout';

    public function handle(
        BillingGatewayRegistry $gateways,
        BillingAccounts $accounts
    ): int {
        $id = $this->argument('billingId');

        $remoteId = $this->argument('remoteId');

        $row = DB::table('billing_subscriptions')
            ->where('id', $id)
            ->where('status', 'unknown')
            ->where('is_open', true)
            ->first();

        if (!$row) {
            $this->error('No recoverable checkout.');

            return self::FAILURE;
        }

        if (
            $row->checkout_ref
            || $row->subscription_ref
        ) {
            $this->error(
                'This checkout already has a provider reference.'
            );

            return self::FAILURE;
        }

        $candidate = clone $row;

        if ($row->provider === 'stripe') {
            $candidate->checkout_ref = $remoteId;
        } else {
            $candidate->subscription_ref = $remoteId;
        }

        try {
            // inspect() checks the provider-side ownership
            // metadata before the reference is attached.
            $gateways
                ->resolve($row->provider)
                ->inspect($candidate);

            $updated = DB::transaction(
                function () use ($row, $candidate, $accounts) {
                    $accounts->lock($row->organization_id);

                    return DB::table('billing_subscriptions')
                        ->where('id', $row->id)
                        ->where('status', 'unknown')
                        ->whereNull('checkout_ref')
                        ->whereNull('subscription_ref')
                        ->update([
                            'checkout_ref' =>
                                $candidate->checkout_ref,

                            'subscription_ref' =>
                                $candidate->subscription_ref,

                            'status' => 'pending',
                            'next_sync_at' => now(),
                            'updated_at' => now(),
                        ]);
                }
            );

            if ($updated !== 1) {
                $this->error('Checkout changed during recovery.');

                return self::FAILURE;
            }
        } catch (Throwable) {
            $this->error(
                'Remote checkout verification failed.'
            );

            return self::FAILURE;
        }

        $this->info(
            'Reference recovered. Verification is scheduled.'
        );

        return self::SUCCESS;
    }
}
