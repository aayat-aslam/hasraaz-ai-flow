<?php

namespace App\Console\Commands\Billing;

use App\Services\Billing\BillingAccounts;
use App\Services\Billing\Gateways\GatewayHttp;
use App\Services\Billing\Gateways\GatewayRegistry;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class RecoverBillingCheckout extends Command
{
    protected $signature =
        'billing:recover {billingId} {remoteId}';

    protected $description =
        'Recover an ambiguous checkout using a verified provider resource';

    public function handle(
        BillingAccounts $accounts,
        GatewayRegistry $gateways,
        GatewayHttp $http
    ): int {
        $row = DB::table('billing_subscriptions')
            ->where('id', $this->argument('billingId'))
            ->where('status', 'unknown')
            ->where('is_open', true)
            ->first();

        if (! $row) {
            $this->error('Recoverable billing record not found.');

            return self::FAILURE;
        }

        // inspect() verifies the remote billing metadata and plan.
        try {
            $remoteId = $http->id(
                $this->argument('remoteId')
            );

            $candidate = clone $row;

            if ($row->provider === 'stripe') {
                $candidate->checkout_reference = $remoteId;
            } else {
                $candidate->subscription_reference = $remoteId;
            }

            $gateways->resolve($row->provider)
                ->inspect($candidate);
        } catch (\Throwable) {
            $this->error(
                'Provider resource verification failed.'
            );

            return self::FAILURE;
        }

        $updated = DB::transaction(function () use (
            $accounts,
            $row,
            $candidate
        ) {
            $accounts->lock($row->organization_id);

            return DB::table('billing_subscriptions')
                ->where('id', $row->id)
                ->where('status', 'unknown')
                ->whereNull('checkout_reference')
                ->whereNull('subscription_reference')
                ->update([
                    'checkout_reference' => $candidate->checkout_reference,

                    'subscription_reference' => $candidate->subscription_reference,

                    'status' => 'pending',

                    'next_sync_at' => now(),

                    'updated_at' => now(),
                ]);
        });

        if (! $updated) {
            $this->error('Billing state changed during recovery.');

            return self::FAILURE;
        }

        $this->info(
            'Remote resource linked. Reconciliation scheduled.'
        );

        return self::SUCCESS;
    }
}
