<?php

namespace App\Console\Commands;

use App\Jobs\SyncBillingSubscription;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class DispatchBillingSync extends Command
{
    protected $signature = 'billing:dispatch';

    protected $description =
        'Dispatch due subscription reconciliation jobs';

    public function handle(): int
    {
        // Recover processes that terminated during checkout.
        DB::table('billing_subscriptions')
            ->where('status', 'creating')
            ->whereNull('checkout_ref')
            ->whereNull('subscription_ref')
            ->where('created_at', '<', now()->subMinutes(2))
            ->update([
                'status' => 'unknown',
                'updated_at' => now(),
            ]);

        $ids = DB::table('billing_subscriptions')
            ->where('is_open', true)
            ->whereNotNull('next_sync_at')
            ->where('next_sync_at', '<=', now())
            ->where(function ($query) {
                $query->whereNotNull('checkout_ref')
                    ->orWhereNotNull('subscription_ref');
            })
            ->where(function ($query) {
                $query->whereNull('lease_expires_at')
                    ->orWhere(
                        'lease_expires_at',
                        '<=',
                        now()
                    );
            })
            ->orderBy('next_sync_at')
            ->limit(100)
            ->pluck('id');

        foreach ($ids as $id) {
            SyncBillingSubscription::dispatch($id);
        }

        $this->info(
            "Dispatched {$ids->count()} billing sync jobs."
        );

        return self::SUCCESS;
    }
}
