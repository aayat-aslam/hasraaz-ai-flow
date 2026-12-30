<?php

namespace Tests\Unit\Assistant;

use App\Services\Assistant\WorkflowGraphAnalysis;
use PHPUnit\Framework\TestCase;

final class WorkflowGraphAnalysisTest extends TestCase
{
    public function test_private_node_configuration_is_not_shared(): void
    {
        $graph = [
            'nodes' => [
                [
                    'id' => 'private-node-id',

                    'type' => 'ai',

                    'data' => [
                        'label' => 'Private Customer',

                        'credential_id' => 'secret-credential-id',

                        'prompt' => 'Private customer information',

                        'api_key' => 'secret-api-key',
                    ],
                ],
            ],

            'edges' => [],
        ];

        $result = (
        new WorkflowGraphAnalysis
        )->analyze($graph);

        $json = json_encode($result);

        $this->assertStringNotContainsString(
            'secret-api-key',

            $json
        );

        $this->assertStringNotContainsString(
            'private-node-id',

            $json
        );

        $this->assertStringNotContainsString(
            'Private Customer',

            $json
        );

        $this->assertStringNotContainsString(
            'Private customer information',

            $json
        );

        $this->assertSame(
            'n1',

            $result['nodes'][0]['key']
        );
    }

    public function test_multiple_ai_nodes_produce_cost_recommendation(): void
    {
        $result = (
        new WorkflowGraphAnalysis
        )->analyze([
            'nodes' => [
                [
                    'id' => 'first',

                    'type' => 'ai',
                ],

                [
                    'id' => 'second',

                    'type' => 'ai',
                ],
            ],

            'edges' => [],
        ]);

        $this->assertSame(
            2,

            $result['statistics']['node_types']['ai']
        );

        $this->assertSame(
            'cost',

            $result['recommendations'][0]['category']
        );
    }
}
