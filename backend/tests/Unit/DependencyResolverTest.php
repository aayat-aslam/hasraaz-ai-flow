<?php

namespace Tests\Unit;

use App\Models\NodeExecution;
use App\Models\WorkflowExecution;
use App\Services\Execution\DependencyResolver;
use Tests\TestCase;

class DependencyResolverTest extends TestCase
{
    public function test_a_single_parent_is_unwrapped_unless_a_map_is_forced(): void
    {
        $resolver = new DependencyResolver;

        $definition = ['edges' => [
            ['source' => 'a', 'target' => 'm'],
            ['source' => 'b', 'target' => 'm'],
        ]];

        $nodes = collect([
            'a' => new NodeExecution([
                'node_key' => 'a',
                'node_type' => 'transform',
                'status' => 'succeeded',
                'output_data' => ['value' => 5],
            ]),
            'b' => new NodeExecution([
                'node_key' => 'b',
                'node_type' => 'transform',
                'status' => 'skipped',
            ]),
        ]);

        $input = fn (bool ...$forceMap) => $resolver->resolveInput(
            new WorkflowExecution,
            $definition,
            'm',
            $nodes,
            ...$forceMap
        );

        $this->assertSame(5, $input());
        $this->assertSame(['a' => 5], $input(true));
    }

    public function test_a_sub_workflow_keeps_the_original_names_in_its_input(): void
    {
        $resolver = new DependencyResolver;

        $edges = [
            ['source' => 'sf_1', 'target' => 'sf_9', '_subflow_source' => 'check', 'sourceHandle' => 'true'],
            ['source' => 'sf_2', 'target' => 'sf_9', '_subflow_source' => 'other', 'sourceHandle' => 'true'],
            ['source' => 'sf_3', 'target' => 'sf_9', '_subflow_source' => 'orders'],
            ['source' => 'plain', 'target' => 'sf_9'],
        ];

        $node = fn (string $key, string $type, mixed $value, ?string $branch = null) => (new NodeExecution)->forceFill([
            'node_key' => $key,
            'node_type' => $type,
            'status' => 'succeeded',
            'branch' => $branch,
            'output_data' => ['value' => $value],
        ]);

        // Found by the ID they really run with.
        $nodes = collect([
            $node('sf_1', 'condition', 1, 'true'),
            $node('sf_2', 'condition', 2, 'false'),
            $node('sf_3', 'transform', 3),
            $node('plain', 'transform', 4),
        ])->keyBy('node_key');

        $this->assertTrue($resolver->dependenciesSettled($edges, $nodes));

        // Without the condition that chose its other branch.
        $this->assertSame(
            ['check' => 1, 'orders' => 3, 'plain' => 4],
            $resolver->resolveInput(new WorkflowExecution, ['edges' => $edges], 'sf_9', $nodes, true)
        );

        // The original name alone finds no node.
        $this->assertFalse($resolver->dependenciesSettled([
            ['source' => 'orders', 'target' => 'sf_9'],
        ], $nodes));
    }
}
