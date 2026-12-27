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

    public int $timeout = 30;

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
