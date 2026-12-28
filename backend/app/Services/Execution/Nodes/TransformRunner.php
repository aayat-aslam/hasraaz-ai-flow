<?php

namespace App\Services\Execution\Nodes;

use App\Contracts\Execution\NodeRunnerInterface;
use App\Exceptions\Execution\NodeFailedException;
use App\Services\Execution\FieldPath;
use App\Services\Execution\NodeResult;

class TransformRunner implements NodeRunnerInterface
{
    public function execute(
        array $node,
        mixed $input,
        string $idempotencyKey
    ): NodeResult {
        $expression = $node['data']['expression'];

        [$exists, $value] = FieldPath::resolve(
            $input,
            $expression
        );

        if (! $exists) {
            throw new NodeFailedException(
                "The field \"{$expression}\" was not found in the node's input."
            );
        }

        return new NodeResult($value);
    }

    public function safeToRepeat(): bool
    {
        return true;
    }
}
