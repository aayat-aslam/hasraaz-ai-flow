<?php

namespace App\Services\Automation;

use App\Contracts\Execution\NodeRunnerInterface;
use App\Exceptions\Execution\NodeFailedException;
use App\Services\Execution\FieldPath;
use App\Services\Execution\NodeResult;
use RuntimeException;

class AutomationNodeRunner implements NodeRunnerInterface
{
    public function execute(
        array $node,
        mixed $input,
        string $idempotencyKey
    ): NodeResult {
        NodeConfiguration::validate($node);

        $data = $node['data'] ?? [];

        return match ($node['type']) {

            'condition' => new NodeResult(
                $input,
                Predicate::evaluate($input, $data)
                    ? 'true'
                    : 'false'
            ),

            'switch' => $this->switch($data, $input),

            'loop' => new NodeResult(
                $this->loop($data, $input)
            ),

            'filter' => new NodeResult(
                $this->filter($data, $input)
            ),

            'merge' => new NodeResult($input),

            'delay' => new NodeResult($input),

            default => throw new RuntimeException(
                'Unsupported automation node.'
            ),
        };
    }

    public function safeToRepeat(): bool
    {
        return true;
    }

    private function switch(
        array $data,
        mixed $input
    ): NodeResult {
        [$exists, $value] = FieldPath::resolve(
            $input,
            $data['switch_field'] ?? '$'
        );

        if ($exists) {

            foreach (NodeConfiguration::cases($data) as $case) {

                if ($value === $case['value']) {

                    return new NodeResult(
                        $input,
                        'case-' . $case['id']
                    );
                }
            }
        }

        return new NodeResult(
            $input,
            'default'
        );
    }

    private function loop(
        array $data,
        mixed $input
    ): array {
        $items = $this->collection($data, $input);

        $result = [];

        foreach ($items as $item) {

            [$exists, $value] = FieldPath::resolve(
                $item,
                $data['item_field'] ?? '$'
            );

            if (!$exists) {
                throw new NodeFailedException(
                    'Loop item field is missing.'
                );
            }

            $result[] = $value;
        }

        return $result;
    }

    private function filter(
        array $data,
        mixed $input
    ): array {
        $items = $this->collection($data, $input);

        return array_values(array_filter(
            $items,
            static fn (mixed $item) =>
            Predicate::evaluate($item, $data)
        ));
    }

    private function collection(
        array $data,
        mixed $input
    ): array {
        [$exists, $collection] = FieldPath::resolve(
            $input,
            $data['collection_field'] ?? '$'
        );

        if (
            !$exists
            || !is_array($collection)
            || !array_is_list($collection)
        ) {
            throw new NodeFailedException(
                'Node requires a JSON array.'
            );
        }

        if (
            count($collection) >
            NodeConfiguration::maxItems($data)
        ) {
            throw new NodeFailedException(
                'Collection exceeds the configured limit.'
            );
        }

        return $collection;
    }
}
