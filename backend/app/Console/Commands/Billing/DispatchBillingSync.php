<?php

namespace App\Console\Commands\Billing;

use App\Jobs\Billing\SyncSubscription;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class DispatchBillingSync extends Command
{
    protected $signature = 'billing:dispatch';

    protected $description =
        'Dispatch due billing subscription reconciliation jobs';

    public function handle(): int
    {
        // Detect a process crash during external checkout creation.
        DB::table('billing_subscriptions')
            ->where('status', 'creating')
            ->where('created_at', '<', now()->subMinutes(2))
            ->whereNull('checkout_reference')
            ->whereNull('subscription_reference')
            ->update([
                'status' => 'unknown',
                'updated_at' => now(),
            ]);

        $subscriptions = DB::table('billing_subscriptions')
            ->where('is_open', true)
            ->whereNotNull('next_sync_at')
            ->where('next_sync_at', '<=', now())
            ->where(function ($query) {
                $query->whereNotNull(
                    'checkout_reference'
                )->orWhereNotNull(
                    'subscription_reference'
                );
            })
            ->where(function ($query) {
                $query->whereNull(
                    'lease_expires_at'
                )->orWhere(
                    'lease_expires_at',
                    '<=',
                    now()
                );
            })
            ->orderBy('next_sync_at')
            ->limit(100)
            ->pluck('id');

        foreach ($subscriptions as $id) {
            SyncSubscription::dispatch((string) $id);
        }

        $this->info(
            "Dispatched {$subscriptions->count()} billing jobs."
        );

        return self::SUCCESS;
    }
}
