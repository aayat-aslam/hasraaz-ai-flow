<?php

namespace App\Jobs;

use App\Services\Execution\ExecutionEngine;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Foundation\Queue\Queueable;

class RunWorkflowNode implements
    ShouldQueue,
    ShouldBeUniqueUntilProcessing
{
    use Queueable;

    public int $tries = 1;

    // Leaves time to save the result after the longest AI request
    // (ai.http_timeout). Must stay below ExecutionEngine::LEASE_SECONDS and
    // the queue's retry_after.
    public int $timeout = 75;

    public int $uniqueFor = 60;

    public bool $failOnTimeout = true;

    public function __construct(
        public string $nodeId
    ) {
        $this->onQueue('workflow');
    }

    public function uniqueId(): string
    {
        return $this->nodeId;
    }

    public function handle(
        ExecutionEngine $engine
    ): void {
        $engine->executeNode(
            $this->nodeId
        );
    }
}
