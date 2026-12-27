<?php

namespace App\Services\Execution\Nodes;

use App\Contracts\Execution\NodeRunnerInterface;
use App\Services\Execution\FieldPath;
use App\Services\Execution\NodeResult;
use InvalidArgumentException;

class ConditionRunner implements NodeRunnerInterface
{
    public function execute(
        array $node,
        mixed $input,
        string $idempotencyKey
    ): NodeResult {
        $configuration = $node['data'];

        [$exists, $actual] = FieldPath::resolve(
            $input,
            $configuration['field']
        );

        $expected = (string) (
            $configuration['value'] ?? ''
        );

        $operator = $configuration['operator'];

        $actualString = match (true) {
            is_bool($actual) =>
            $actual ? 'true' : 'false',

            is_scalar($actual) =>
            (string) $actual,

            default => null,
        };

        $result = match ($operator) {
            'exists' => $exists,

            'equals' =>
                $exists &&
                $actualString !== null &&
                $actualString === $expected,

            'not_equals' =>
                $exists &&
                $actualString !== null &&
                $actualString !== $expected,

            'contains' =>
                $exists &&
                $actualString !== null &&
                str_contains(
                    $actualString,
                    $expected
                ),

            default => throw new InvalidArgumentException(
                'Unsupported condition operator.'
            ),
        };

        return new NodeResult(
            value: $input,

            branch: $result
                ? 'true'
                : 'false'
        );
    }

    public function safeToRepeat(): bool
    {
        return true;
    }
}
