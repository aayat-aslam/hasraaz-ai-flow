<?php

namespace App\Services\Execution\Nodes;

use App\Contracts\Execution\NodeRunnerInterface;
use App\Exceptions\Execution\NodeFailedException;
use App\Services\Execution\FieldPath;
use App\Services\Execution\NodeResult;

class OutputRunner implements NodeRunnerInterface
{
    public function execute(
        array $node,
        mixed $input,
        string $idempotencyKey
    ): NodeResult {
        $field = $node['data']['field'] ?? null;

        if (! $field) {
            return new NodeResult($input);
        }

        [$exists, $value] = FieldPath::resolve(
            $input,
            $field
        );

        if (! $exists) {
            throw new NodeFailedException(
                "The field \"{$field}\" was not found in the node's input."
            );
        }

        return new NodeResult($value);
    }

    public function safeToRepeat(): bool
    {
        return true;
    }
}
