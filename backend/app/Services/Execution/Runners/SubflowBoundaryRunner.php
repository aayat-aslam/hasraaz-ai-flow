<?php

namespace App\Services\Execution\Runners;

use App\Contracts\Execution\NodeRunnerInterface;
use App\Services\Execution\NodeResult;
use App\Services\Execution\Nodes\OutputRunner;

final class SubflowBoundaryRunner implements NodeRunnerInterface
{
    public function execute(
        array $node,
        mixed $input,
        string $idempotencyKey
    ): NodeResult {
        // It can stand for the output of the sub-workflow, which may return
        // one field. Without a field this is the input as it is.
        return (new OutputRunner)->execute(
            $node,
            $input,
            $idempotencyKey
        );
    }

    public function safeToRepeat(): bool
    {
        return true;
    }
}
