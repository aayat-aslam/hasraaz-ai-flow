<?php

namespace App\Services\Execution;

final readonly class ExecutionContext
{
    public function __construct(
        public string $executionId,

        public string $nodeExecutionId,

        public string $leaseToken,
    ) {}
}
