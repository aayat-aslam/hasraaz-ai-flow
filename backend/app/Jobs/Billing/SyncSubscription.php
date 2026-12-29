<?php

namespace App\Jobs\Billing;

use App\Services\Billing\SubscriptionSynchronizer;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

final class SyncSubscription implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 60;

    public int $uniqueFor = 120;

    public function __construct(
        public string $subscriptionId
    ) {
        $this->onQueue('billing');
    }

    public function uniqueId(): string
    {
        return $this->subscriptionId;
    }

    public function handle(
        SubscriptionSynchronizer $synchronizer
    ): void {
        $synchronizer->sync(
            $this->subscriptionId
        );
    }
}
