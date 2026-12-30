<?php

namespace App\Services\Execution;

use App\Models\Workflow;
use App\Models\WorkflowVersion;
use App\Services\Automation\NodeConfiguration;
use App\Services\Templates\CanonicalJson;
use App\Services\Workflow\NodeName;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class SubworkflowCompiler
{
    private const MAX_NODES = 100;

    private const MAX_EDGES = 200;

    private const MAX_DEPENDENCIES = 100;

    private const MAX_BYTES = 262144;

    public function assertAuthoredGraph(array $graph): void
    {
        foreach ($graph['nodes'] ?? [] as $node) {
            if (
                ($node['type'] ?? null)
                === 'subflow_boundary'
            ) {
                $this->fail(
                    'Internal sub-workflow nodes cannot be authored directly.'
                );
            }

            if (
                isset($node['data']['_subflow_origin'])
                || isset($node['data']['_subflow_source'])
            ) {
                $this->fail(
                    'Reserved sub-workflow metadata.'
                );
            }
        }

        foreach ($graph['edges'] ?? [] as $edge) {
            if (
                array_key_exists(
                    '_subflow_source',
                    $edge
                )
            ) {
                $this->fail(
                    'Reserved sub-workflow edge metadata.'
                );
            }
        }
    }

    public function compile(
        Workflow $parent,
        array $definition
    ): array {
        $this->assertAuthoredGraph($definition);

        $dependencies = [];

        $calls = array_values(
            array_filter(
                $definition['nodes'],
                fn (array $node): bool => $node['type'] === 'subworkflow'
            )
        );

        // A workflow without sub-workflows keeps the limits it always had.
        if (! $calls) {
            return [
                'definition' => $definition,
                'dependencies' => [],
            ];
        }

        $this->assertLimits($definition);

        foreach ($calls as $call) {
            $versionId =
                $call['data']['workflow_version_id']
                ?? null;

            if (
                ! is_string($versionId)
                || ! Str::isUuid($versionId)
            ) {
                $this->fail(
                    'A published sub-workflow version is required.'
                );
            }

            $version = WorkflowVersion::query()
                ->whereKey($versionId)
                ->whereHas(
                    'workflow',
                    function ($query) use ($parent) {
                        $query->where(
                            'organization_id',
                            $parent->organization_id
                        )->where(
                            'status',
                            '!=',
                            'archived'
                        );
                    }
                )
                ->with('workflow')
                ->first();

            if (! $version) {
                $this->fail(
                    'Referenced sub-workflow is unavailable.'
                );
            }

            if ($version->workflow_id === $parent->id) {
                $this->fail(
                    'A workflow cannot reference itself.'
                );
            }

            $inherited =
                $version->subflow_dependencies ?? [];

            foreach ($inherited as $dependency) {
                if (
                    $dependency['workflow_id']
                    === $parent->id
                ) {
                    $this->fail(
                        'Recursive sub-workflow dependency detected.'
                    );
                }

                $dependencies[
                $dependency['version_id']
                ] = $dependency;
            }

            $dependencies[$version->id] = [
                'workflow_id' => $version->workflow_id,

                'version_id' => $version->id,

                'version' => $version->version,
            ];

            if (
                count($dependencies)
                > self::MAX_DEPENDENCIES
            ) {
                $this->fail(
                    'Too many sub-workflow dependencies.'
                );
            }

            $definition = $this->expand(
                $definition,
                $call,
                $version
            );

            $this->assertLimits($definition);
        }

        return [
            'definition' => $definition,

            'dependencies' => array_values(
                $dependencies
            ),
        ];
    }

    private function expand(
        array $graph,
        array $call,
        WorkflowVersion $version
    ): array {
        $child = $version->definition;

        $triggers = [];

        $outputs = [];

        foreach ($child['nodes'] as $node) {
            if ($node['type'] === 'trigger') {
                $triggers[] = $node;
            }

            if ($node['type'] === 'output') {
                $outputs[] = $node;
            }

            if ($node['type'] === 'subworkflow') {
                $this->fail(
                    'Referenced version has not been compiled.'
                );
            }
        }

        if (
            count($triggers) !== 1
            || count($outputs) !== 1
        ) {
            $this->fail(
                'Reusable workflows require exactly one trigger and one output.'
            );
        }

        $trigger = $triggers[0];

        $output = $outputs[0];

        if (NodeConfiguration::triggerMode($child) !== 'manual') {
            $this->fail(
                'Only manually triggered workflows can be reused.'
            );
        }

        $callId = $call['id'];

        $entryId = $this->generatedId(
            $callId,
            'entry'
        );

        $exitId = $callId;

        $renamed = [];

        foreach ($child['nodes'] as $node) {
            $renamed[$node['id']] =
                $this->generatedId(
                    $callId,
                    'node:'.$node['id']
                );
        }

        $nodes = array_values(
            array_filter(
                $graph['nodes'],

                fn (array $node): bool => $node['id'] !== $callId
            )
        );

        $entryData = [
            'label' => 'Sub-workflow input',

            '_subflow_origin' => [
                'version_id' => $version->id,

                'invocation_id' => $callId,
            ],
        ];

        if (
            array_key_exists(
                'input_mapping',
                $call['data']
            )
        ) {
            $entryData['input_mapping'] =
                $call['data']['input_mapping'];
        }

        $exitData = [
            'label' => 'Sub-workflow output',

            '_subflow_origin' => [
                'version_id' => $version->id,

                'invocation_id' => $callId,
            ],
        ];

        if (
            array_key_exists(
                'output_mapping',
                $call['data']
            )
        ) {
            $exitData['output_mapping'] =
                $call['data']['output_mapping'];
        }

        $nodes[] = [
            'id' => $entryId,

            'type' => 'subflow_boundary',

            'position' => $call['position'],

            'data' => $entryData,
        ];

        foreach ($child['nodes'] as $node) {
            $originalId = $node['id'];

            $node['id'] = $renamed[$originalId];

            if (
                in_array(
                    $node['type'],
                    ['trigger', 'output'],
                    true
                )
            ) {
                // Its name comes from the type when it has no label.
                $node['data']['label'] = NodeName::for($node);

                $node['type'] = 'subflow_boundary';
            }

            $node['data']['_subflow_origin'] = [
                'version_id' => $version->id,

                'invocation_id' => $callId,

                'original_node_id' => $originalId,
            ];

            $nodes[] = $node;
        }

        $nodes[] = [
            'id' => $exitId,

            'type' => 'subflow_boundary',

            'position' => $call['position'],

            'data' => $exitData,
        ];

        $edges = [];

        foreach ($graph['edges'] as $edge) {
            // All incoming call edges go to its input.
            if ($edge['target'] === $callId) {
                $edge['target'] = $entryId;
            }

            // Outgoing edges keep their source ID,
            // because the exit retains the call ID.
            $edges[] = $edge;
        }

        foreach ($child['edges'] as $edge) {
            $source = $edge['source'];

            $target = $edge['target'];

            // Older versions have no trusted compiler
            // aliases, so derive aliases from node IDs.
            $logicalSource =
                $version->source_definition !== null
                    ? (
                        $edge['_subflow_source']
                        ?? $source
                    )
                    : $source;

            $edge['id'] = $this->generatedId(
                $callId,
                'edge:'.$edge['id']
            );

            $edge['source'] = $renamed[$source];

            $edge['target'] = $renamed[$target];

            $edge['_subflow_source'] = $logicalSource;

            $edges[] = $edge;
        }

        $edges[] = [
            'id' => $this->generatedId(
                $callId,
                'entry-edge'
            ),

            'source' => $entryId,

            'target' => $renamed[$trigger['id']],
        ];

        $edges[] = [
            'id' => $this->generatedId(
                $callId,
                'exit-edge'
            ),

            'source' => $renamed[$output['id']],

            'target' => $exitId,
        ];

        $this->assertUniqueIds(
            $nodes,
            $edges
        );

        // With the settings, which every definition must have.
        return [
            ...$graph,

            'nodes' => $nodes,

            'edges' => $edges,
        ];
    }

    private function generatedId(
        string $invocationId,
        string $subject
    ): string {
        return 'sf_'.substr(
            hash(
                'sha256',
                $invocationId.':'.$subject
            ),
            0,
            24
        );
    }

    private function assertUniqueIds(
        array $nodes,
        array $edges
    ): void {
        $nodeIds = array_column(
            $nodes,
            'id'
        );

        $edgeIds = array_column(
            $edges,
            'id'
        );

        if (
            count($nodeIds)
            !== count(array_unique($nodeIds))
            || count($edgeIds)
            !== count(array_unique($edgeIds))
        ) {
            $this->fail(
                'Generated sub-workflow identifier collision.'
            );
        }
    }

    private function assertLimits(
        array $graph
    ): void {
        if (
            count($graph['nodes']) > self::MAX_NODES
            || count($graph['edges']) > self::MAX_EDGES
            || strlen(
                CanonicalJson::encode($graph)
            ) > self::MAX_BYTES
        ) {
            $this->fail(
                'Compiled workflow exceeds execution limits.'
            );
        }
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages([
            'definition' => [$message],
        ]);
    }
}
