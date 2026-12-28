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
        $resolver = new DependencyResolver();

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
            new WorkflowExecution(),
            $definition,
            'm',
            $nodes,
            ...$forceMap
        );

        $this->assertSame(5, $input());
        $this->assertSame(['a' => 5], $input(true));
    }
}
