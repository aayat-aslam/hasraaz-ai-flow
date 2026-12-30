<?php

namespace App\Services\Assistant;

use App\Services\Workflow\WorkflowGraphValidator;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class AssistantGraphBuilder
{
    public function __construct(
        private AssistantNodeCatalog $catalog,

        private WorkflowGraphValidator $validator,
    ) {}

    public function build(
        array $response,
        string $mode,
        array $sourceKeys = []
    ): array {
        $data = Validator::make($response, [

            'title' => [
                'required',
                'string',
                'max:150',
            ],

            'summary' => [
                'required',
                'string',
                'max:2000',
            ],

            'nodes' => [
                'present',
                'array',
                'max:'.config('assistant.max_nodes'),
            ],

            'nodes.*' => [
                'required',
                'array:key,type,label,configuration_hint',
            ],

            'nodes.*.key' => [
                'required',
                'string',
                'regex:/^[a-zA-Z][a-zA-Z0-9_-]{0,39}$/',
                'distinct:strict',
            ],

            'nodes.*.type' => [
                'required',
                Rule::in($this->catalog->types()),
            ],

            'nodes.*.label' => [
                'required',
                'string',
                'max:100',
            ],

            'nodes.*.configuration_hint' => [
                'present',
                'string',
                'max:1000',
            ],

            'edges' => [
                'present',
                'array',
                'max:'.config('assistant.max_edges'),
            ],

            'edges.*' => [
                'required',
                'array:source,target,branch',
            ],

            'edges.*.source' => [
                'required',
                'string',
            ],

            'edges.*.target' => [
                'required',
                'string',
            ],

            'edges.*.branch' => [
                'required',
                'in:default,true,false',
            ],

            'recommendations' => [
                'present',
                'array',
                'max:'.config(
                    'assistant.max_recommendations'
                ),
            ],

            'recommendations.*' => [
                'required',
                'array:category,node_key,message',
            ],

            'recommendations.*.category' => [
                'required',
                'in:performance,cost,reliability,security,configuration',
            ],

            'recommendations.*.node_key' => [
                'present',
                'string',
                'max:40',
            ],

            'recommendations.*.message' => [
                'required',
                'string',
                'max:1000',
            ],

        ])->validate();

        if ($mode === 'review') {
            if ($data['nodes'] || $data['edges']) {
                $this->fail(
                    'Review mode cannot create a replacement graph.'
                );
            }

            $this->validateRecommendations(
                $data['recommendations'],
                $sourceKeys
            );

            return [
                'title' => $data['title'],

                'summary' => $data['summary'],

                'definition' => null,

                'configuration_hints' => [],

                'recommendations' => $data['recommendations'],
            ];
        }

        if (! in_array(
            $mode,
            ['generate', 'optimize'],
            true
        )) {
            $this->fail('Unsupported generation mode.');
        }

        $nodesByKey = [];

        $indegree = [];

        $outgoing = [];

        $triggers = [];

        $outputs = [];

        foreach ($data['nodes'] as $node) {
            $key = $node['key'];

            $nodesByKey[$key] = $node;

            $indegree[$key] = 0;

            $outgoing[$key] = [];

            if ($node['type'] === 'trigger') {
                $triggers[] = $key;
            }

            if ($node['type'] === 'output') {
                $outputs[] = $key;
            }
        }

        if (
            count($triggers) !== 1
            || count($outputs) < 1
        ) {
            $this->fail(
                'Graph requires one trigger and at least one output.'
            );
        }

        $pairs = [];

        foreach ($data['edges'] as $edge) {
            $source = $edge['source'];

            $target = $edge['target'];

            if (
                ! isset($nodesByKey[$source])
                || ! isset($nodesByKey[$target])
                || $source === $target
            ) {
                $this->fail(
                    'Invalid graph dependency.'
                );
            }

            $pair = $source.':'.$target;

            if (isset($pairs[$pair])) {
                $this->fail(
                    'Duplicate graph edge.'
                );
            }

            $pairs[$pair] = true;

            $sourceType =
                $nodesByKey[$source]['type'];

            if ($sourceType === 'output') {
                $this->fail(
                    'Output node cannot have successors.'
                );
            }

            if (
                $sourceType === 'condition'
                && $edge['branch'] === 'default'
            ) {
                $this->fail(
                    'Condition requires true or false branch.'
                );
            }

            if (
                $sourceType !== 'condition'
                && $edge['branch'] !== 'default'
            ) {
                $this->fail(
                    'Unexpected branch handle.'
                );
            }

            $outgoing[$source][] = $edge;

            $indegree[$target]++;
        }

        foreach ($nodesByKey as $key => $node) {
            if ($node['type'] === 'trigger') {
                if ($indegree[$key] !== 0) {
                    $this->fail(
                        'Trigger cannot have predecessors.'
                    );
                }
            } elseif ($indegree[$key] === 0) {
                $this->fail(
                    'Unreachable workflow node.'
                );
            }

            if (
                $node['type'] !== 'output'
                && ! $outgoing[$key]
            ) {
                $this->fail(
                    'Non-output node requires a successor.'
                );
            }

            if ($node['type'] === 'condition') {
                $branches = array_column(
                    $outgoing[$key],
                    'branch'
                );

                sort($branches);

                if ($branches !== ['false', 'true']) {
                    $this->fail(
                        'Condition requires exactly one true and one false edge.'
                    );
                }
            }
        }

        // Kahn's topological sorting algorithm.
        $queue = [$triggers[0]];

        $remaining = $indegree;

        $depth = [
            $triggers[0] => 0,
        ];

        $ordered = [];

        while ($queue) {
            $key = array_shift($queue);

            $ordered[] = $key;

            foreach ($outgoing[$key] as $edge) {
                $target = $edge['target'];

                $depth[$target] = max(
                    $depth[$target] ?? 0,

                    ($depth[$key] ?? 0) + 1
                );

                $remaining[$target]--;

                if ($remaining[$target] === 0) {
                    $queue[] = $target;
                }
            }
        }

        if (
            count($ordered)
            !== count($nodesByKey)
        ) {
            $this->fail(
                'Graph contains a cycle or unreachable dependency.'
            );
        }

        $layoutRows = [];

        $nodes = [];

        $hints = [];

        foreach ($ordered as $key) {
            $node = $nodesByKey[$key];

            $level = $depth[$key] ?? 0;

            $row = $layoutRows[$level] ?? 0;

            $layoutRows[$level] = $row + 1;

            $nodeData = [
                'label' => $node['label'],
            ];

            if (
                $this->catalog
                    ->requiresConfiguration(
                        $node['type']
                    )
            ) {
                $nodeData['needs_configuration'] = true;
            }

            $nodes[] = [
                'id' => $key,

                'type' => $node['type'],

                'position' => [
                    'x' => 80 + ($level * 280),

                    'y' => 80 + ($row * 150),
                ],

                'data' => $nodeData,
            ];

            $hints[$key] =
                $node['configuration_hint'];
        }

        $edges = [];

        foreach ($data['edges'] as $index => $edge) {
            $record = [
                'id' => 'edge-'.($index + 1),

                'source' => $edge['source'],

                'target' => $edge['target'],
            ];

            if ($edge['branch'] !== 'default') {
                $record['sourceHandle'] =
                    $edge['branch'];
            }

            $edges[] = $record;
        }

        $definition = [
            'nodes' => $nodes,

            'edges' => $edges,

            'settings' => [],
        ];

        // Reuse the Phase 3 graph validator.
        $this->validator->validateStructure(
            $definition
        );

        $this->validateRecommendations(
            $data['recommendations'],

            array_keys($nodesByKey)
        );

        return [
            'title' => $data['title'],

            'summary' => $data['summary'],

            'definition' => $definition,

            'configuration_hints' => $hints,

            'recommendations' => $data['recommendations'],
        ];
    }

    private function validateRecommendations(
        array $recommendations,
        array $validKeys
    ): void {
        foreach ($recommendations as $recommendation) {
            $key = $recommendation['node_key'];

            if (
                $key !== ''
                && ! in_array(
                    $key,
                    $validKeys,
                    true
                )
            ) {
                $this->fail(
                    'Recommendation references an unknown node.'
                );
            }
        }
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages([
            'generation' => [$message],
        ]);
    }
}
