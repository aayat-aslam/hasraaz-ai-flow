<?php

namespace App\Services\Workflow;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class WorkflowGraphValidator
{
    private const NODE_TYPES = [
        'trigger',
        'ai',
        'condition',
        'http',
        'transform',
        'output',
    ];

    public function validateStructure(array $definition): void
    {
        $validator = Validator::make($definition, [
            'nodes' => ['required', 'array', 'max:200'],
            'nodes.*.id' => ['required', 'string', 'max:100'],
            'nodes.*.type' => [
                'required',
                'string',
                'in:' . implode(',', self::NODE_TYPES),
            ],
            'nodes.*.position' => ['required', 'array'],
            'nodes.*.position.x' => ['required', 'numeric'],
            'nodes.*.position.y' => ['required', 'numeric'],
            'nodes.*.data' => ['required', 'array'],

            'edges' => ['required', 'array', 'max:500'],
            'edges.*.id' => ['required', 'string', 'max:100'],
            'edges.*.source' => ['required', 'string'],
            'edges.*.target' => ['required', 'string'],

            'settings' => ['sometimes', 'array'],
        ]);

        if ($validator->fails()) {
            throw ValidationException::withMessages(
                $validator->errors()->toArray()
            );
        }

        $nodeIds = collect($definition['nodes'])->pluck('id');

        if ($nodeIds->unique()->count() !== $nodeIds->count()) {
            throw ValidationException::withMessages([
                'nodes' => ['Duplicate node IDs are not allowed.'],
            ]);
        }

        $edgeIds = collect($definition['edges'])->pluck('id');

        if ($edgeIds->unique()->count() !== $edgeIds->count()) {
            throw ValidationException::withMessages([
                'edges' => ['Duplicate edge IDs are not allowed.'],
            ]);
        }

        $this->validateConnections($definition);
    }

    private function validateConnections(array $definition): void
    {
        $nodeIds = collect($definition['nodes'])
            ->pluck('id')
            ->flip();

        foreach ($definition['edges'] as $edge) {
            if (!$nodeIds->has($edge['source'])) {
                throw ValidationException::withMessages([
                    'edges' => [
                        "Unknown source node: {$edge['source']}",
                    ],
                ]);
            }

            if (!$nodeIds->has($edge['target'])) {
                throw ValidationException::withMessages([
                    'edges' => [
                        "Unknown target node: {$edge['target']}",
                    ],
                ]);
            }

            if ($edge['source'] === $edge['target']) {
                throw ValidationException::withMessages([
                    'edges' => [
                        'A node cannot connect to itself.',
                    ],
                ]);
            }
        }
    }

    public function validateForPublishing(array $definition): void
    {
        $this->validateStructure($definition);

        $nodes = collect($definition['nodes']);

        if ($nodes->isEmpty()) {
            throw ValidationException::withMessages([
                'nodes' => ['A workflow must contain at least one node.'],
            ]);
        }

        $triggers = $nodes->where('type', 'trigger');

        if ($triggers->count() !== 1) {
            throw ValidationException::withMessages([
                'nodes' => [
                    'A published workflow must have exactly one trigger.',
                ],
            ]);
        }

        $nodeIds = $nodes->pluck('id')->flip();

        $edges = collect($definition['edges']);

        $triggerId = $triggers->first()['id'];

        $visited = [];
        $queue = [$triggerId];

        while (!empty($queue)) {
            $current = array_shift($queue);

            if (isset($visited[$current])) {
                continue;
            }

            $visited[$current] = true;

            $targets = $edges
                ->where('source', $current)
                ->pluck('target');

            foreach ($targets as $target) {
                if (!isset($visited[$target])) {
                    $queue[] = $target;
                }
            }
        }

        if (count($visited) !== $nodeIds->count()) {
            throw ValidationException::withMessages([
                'nodes' => [
                    'Every node must be reachable from the trigger.',
                ],
            ]);
        }

        $outputs = $nodes->where('type', 'output');

        if ($outputs->isEmpty()) {
            throw ValidationException::withMessages([
                'nodes' => [
                    'A published workflow needs at least one output node.',
                ],
            ]);
        }

        foreach ($nodes as $node) {
            if (
                in_array($node['type'], ['ai', 'http'], true)
                && empty($node['data']['provider'])
                && $node['type'] === 'ai'
            ) {
                throw ValidationException::withMessages([
                    'nodes' => [
                        "AI node {$node['id']} needs a provider.",
                    ],
                ]);
            }
        }
    }
}
