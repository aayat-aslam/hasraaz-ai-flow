<?php

namespace App\Jobs;

use App\Services\Billing\BillingReconciler;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SyncBillingSubscription implements
    ShouldQueue,
    ShouldBeUniqueUntilProcessing
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 60;

    public int $uniqueFor = 90;

    public function __construct(
        public readonly string $subscriptionId
    ) {
        $this->onQueue('billing');
    }

    public function uniqueId(): string
    {
        return $this->subscriptionId;
    }

    public function handle(BillingReconciler $reconciler): void
    {
        $reconciler->sync($this->subscriptionId);
    }
}
