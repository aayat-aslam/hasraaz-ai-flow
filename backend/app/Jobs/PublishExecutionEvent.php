<?php

namespace App\Jobs;

use App\Services\Monitoring\ExecutionEventRelay;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Sends everything that waits for one execution. A failed message is tried
 * again by monitoring:dispatch-events, not by the queue.
 */
class PublishExecutionEvent implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    // Longer than the broadcaster waits for an answer (client_options in
    // config/broadcasting.php).
    public int $timeout = 20;

    public int $uniqueFor = 60;

    public function __construct(
        public string $executionId
    ) {
        $this->onQueue('monitoring');
    }

    public function uniqueId(): string
    {
        return $this->executionId;
    }

    public function handle(ExecutionEventRelay $relay): void
    {
        $relay->deliver($this->executionId);
    }
}
