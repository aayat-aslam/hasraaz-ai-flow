<?php

namespace Tests\Unit\Assistant;

use App\Services\Assistant\AssistantGraphBuilder;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class AssistantGraphBuilderTest extends TestCase
{
    private function node(
        string $key,
        string $type
    ): array {
        return [
            'key' => $key,

            'type' => $type,

            'label' => $key,

            'configuration_hint' => 'Complete node configuration.',
        ];
    }

    private function graph(): array
    {
        return [
            'title' => 'Example AI Workflow',

            'summary' => 'Process text using AI.',

            'nodes' => [
                $this->node('start', 'trigger'),

                $this->node('process', 'ai'),

                $this->node('end', 'output'),
            ],

            'edges' => [
                [
                    'source' => 'start',

                    'target' => 'process',

                    'branch' => 'default',
                ],

                [
                    'source' => 'process',

                    'target' => 'end',

                    'branch' => 'default',
                ],
            ],

            'recommendations' => [
                [
                    'category' => 'configuration',

                    'node_key' => 'process',

                    'message' => 'Select an organization AI credential.',
                ],
            ],
        ];
    }

    public function test_valid_graph_is_materialized(): void
    {
        $result = app(
            AssistantGraphBuilder::class
        )->build(
            $this->graph(),

            'generate'
        );

        $this->assertCount(
            3,

            $result['definition']['nodes']
        );

        $this->assertCount(
            2,

            $result['definition']['edges']
        );
    }

    public function test_ai_node_requires_configuration(): void
    {
        $result = app(
            AssistantGraphBuilder::class
        )->build(
            $this->graph(),

            'generate'
        );

        $this->assertTrue(
            $result['definition']['nodes'][1]['data']['needs_configuration']
        );
    }

    /** A chain of this many nodes. */
    private function chain(int $count): array
    {
        $keys = array_map(fn (int $index) => "n{$index}", range(1, $count));
        $type = fn (int $index) => [0 => 'trigger', $count - 1 => 'output'][$index] ?? 'ai';

        return [
            ...$this->graph(),
            'nodes' => array_map(fn (string $key, int $index) => $this->node($key, $type($index)), $keys, array_keys($keys)),
            'edges' => array_map(
                fn (string $from, string $to) => ['source' => $from, 'target' => $to, 'branch' => 'default'],
                array_slice($keys, 0, -1),
                array_slice($keys, 1)
            ),
            'recommendations' => [],
        ];
    }

    private function refusedFields(array $graph): array
    {
        try {
            app(AssistantGraphBuilder::class)->build($graph, 'generate');
        } catch (ValidationException $exception) {
            return array_keys($exception->errors());
        }

        return [];
    }

    public function test_graph_size_is_limited(): void
    {
        $this->assertSame([], $this->refusedFields($this->chain(20)));
        $this->assertSame(['nodes'], $this->refusedFields($this->chain(21)));

        $edges = array_fill(0, 41, $this->graph()['edges'][0]);
        $this->assertSame(['edges'], $this->refusedFields([...$this->graph(), 'edges' => $edges]));
    }

    public function test_recommendation_for_an_unknown_node_is_rejected(): void
    {
        $graph = $this->graph();
        $graph['recommendations'][0]['node_key'] = 'missing';

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('Recommendation references an unknown node.');

        app(AssistantGraphBuilder::class)->build($graph, 'generate');
    }

    public function test_unknown_node_type_is_rejected(): void
    {
        $graph = $this->graph();

        $graph['nodes'][1]['type'] =
            'shell_command';

        $this->expectException(
            ValidationException::class
        );

        app(AssistantGraphBuilder::class)
            ->build($graph, 'generate');
    }

    public function test_forged_credentials_are_rejected(): void
    {
        $graph = $this->graph();

        $graph['nodes'][1]['credential_id'] =
            'unauthorized-credential';

        $this->expectException(
            ValidationException::class
        );

        app(AssistantGraphBuilder::class)
            ->build($graph, 'generate');
    }

    public function test_duplicate_ids_are_rejected(): void
    {
        $graph = $this->graph();

        $graph['nodes'][1]['key'] =
            'start';

        $this->expectException(
            ValidationException::class
        );

        app(AssistantGraphBuilder::class)
            ->build($graph, 'generate');
    }

    public function test_missing_dependency_is_rejected(): void
    {
        $graph = $this->graph();

        $graph['edges'][0]['target'] =
            'missing';

        $this->expectException(
            ValidationException::class
        );

        app(AssistantGraphBuilder::class)
            ->build($graph, 'generate');
    }

    public function test_cycle_is_rejected(): void
    {
        $graph = $this->graph();

        $graph['nodes'][] =
            $this->node('other', 'transform');

        $graph['edges'][] = [
            'source' => 'process',

            'target' => 'other',

            'branch' => 'default',
        ];

        $graph['edges'][] = [
            'source' => 'other',

            'target' => 'process',

            'branch' => 'default',
        ];

        $this->expectException(
            ValidationException::class
        );

        app(AssistantGraphBuilder::class)
            ->build($graph, 'generate');
    }

    public function test_review_does_not_create_graph(): void
    {
        $result = app(
            AssistantGraphBuilder::class
        )->build([
            'title' => 'Workflow review',

            'summary' => 'Potential improvements',

            'nodes' => [],

            'edges' => [],

            'recommendations' => [
                [
                    'category' => 'cost',

                    'node_key' => 'n1',

                    'message' => 'Review unnecessary AI calls.',
                ],
            ],
        ], 'review', ['n1']);

        $this->assertNull(
            $result['definition']
        );

        $this->assertCount(
            1,
            $result['recommendations']
        );
    }

    public function test_review_rejects_replacement_graph(): void
    {
        $this->expectException(
            ValidationException::class
        );

        app(AssistantGraphBuilder::class)
            ->build(
                $this->graph(),

                'review'
            );
    }

    public function test_condition_has_valid_branches(): void
    {
        $graph = [
            'title' => 'Conditional workflow',

            'summary' => 'Route incoming data.',

            'nodes' => [
                $this->node('start', 'trigger'),

                $this->node('check', 'condition'),

                $this->node('accepted', 'output'),

                $this->node('rejected', 'output'),
            ],

            'edges' => [
                [
                    'source' => 'start',

                    'target' => 'check',

                    'branch' => 'default',
                ],

                [
                    'source' => 'check',

                    'target' => 'accepted',

                    'branch' => 'true',
                ],

                [
                    'source' => 'check',

                    'target' => 'rejected',

                    'branch' => 'false',
                ],
            ],

            'recommendations' => [],
        ];

        $result = app(
            AssistantGraphBuilder::class
        )->build($graph, 'generate');

        $this->assertSame(
            'true',

            $result['definition']['edges'][1]['sourceHandle']
        );

        $this->assertSame(
            'false',

            $result['definition']['edges'][2]['sourceHandle']
        );
    }

    public function test_layout_progresses_through_the_dag(): void
    {
        $result = app(
            AssistantGraphBuilder::class
        )->build(
            $this->graph(),

            'generate'
        );

        $nodes = $result['definition']['nodes'];

        $this->assertLessThan(
            $nodes[1]['position']['x'],

            $nodes[0]['position']['x']
        );

        $this->assertLessThan(
            $nodes[2]['position']['x'],

            $nodes[1]['position']['x']
        );
    }
}
