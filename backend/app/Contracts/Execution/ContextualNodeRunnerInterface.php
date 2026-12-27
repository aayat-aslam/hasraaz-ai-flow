<?php

namespace App\Contracts\Execution;

use App\Services\Execution\ExecutionContext;
use App\Services\Execution\NodeResult;

interface ContextualNodeRunnerInterface
{
    public function executeWithContext(
        array $node,

        mixed $input,

        ExecutionContext $context
    ): NodeResult;

    /**
     * See NodeRunnerInterface::safeToRepeat().
     */
    public function safeToRepeat(): bool;
}
