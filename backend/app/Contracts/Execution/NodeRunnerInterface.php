<?php

namespace App\Contracts\Execution;

use App\Services\Execution\NodeResult;

interface NodeRunnerInterface
{
    public function execute(
        array $node,
        mixed $input
    ): NodeResult;
}
