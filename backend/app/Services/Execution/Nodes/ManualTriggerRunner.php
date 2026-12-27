<?php

namespace App\Services\Execution\Nodes;

use App\Contracts\Execution\NodeRunnerInterface;
use App\Services\Execution\NodeResult;

class ManualTriggerRunner implements NodeRunnerInterface
{
    public function execute(
        array $node,
        mixed $input
    ): NodeResult {
        return new NodeResult(
            value: $input
        );
    }
}
