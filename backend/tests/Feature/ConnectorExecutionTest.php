<?php

namespace Tests\Feature;

use App\Models\IntegrationConnection;
use App\Models\NodeExecution;
use App\Models\Workflow;
use App\Models\WorkflowVersion;
use App\Services\Connectors\ConnectionService;
use App\Services\Connectors\ConnectorNodeRunner;
use App\Services\Connectors\Http\ConnectorResponse;
use App\Services\Connectors\Http\ConnectorTransport;
use App\Services\Execution\ExecutionContext;
use App\Services\Execution\ExecutionEngine;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Mockery;
use RuntimeException;

class ConnectorExecutionTest extends AutomationTestCase
{
    private function fixture(): array
    {
        // Otherwise start() runs the node itself, with the real transport.
        Queue::fake();

        [$user, $organization] =
            $this->publishedWorkflow();

        $connection = IntegrationConnection::create([

            'organization_id' => $organization->id,

            'created_by' => $user->id,

            'provider' => 'slack',

            'name' => 'Slack test',

            'status' => 'active',

            'settings' => [],

            'scopes' => ['chat:write'],

            'secrets' => [
                'access_token' => 'test-token',
            ],
        ]);

        $node = [

            'id' => 'connector-node',

            'type' => 'connector',

            'position' => [

                'x' => 200,

                'y' => 0,
            ],

            'data' => [

                'label' => 'Slack connector',

                'connector_action' => 'slack.send_message',

                'connection_id' => $connection->id,

                'parameters_json' => '{"channel_id":"C0123456789"}',
            ],
        ];

        // Create the workflow in the same organization.
        $definition = [

            'nodes' => [

                [
                    'id' => 'trigger',

                    'type' => 'trigger',

                    'position' => ['x' => 0, 'y' => 0],

                    'data' => [
                        'label' => 'Trigger',

                        'mode' => 'manual',
                    ],
                ],

                $node,

                [
                    'id' => 'output',

                    'type' => 'output',

                    'position' => ['x' => 400, 'y' => 0],

                    'data' => [
                        'label' => 'Output',
                    ],
                ],
            ],

            'edges' => [

                [
                    'id' => 'edge1',

                    'source' => 'trigger',

                    'target' => 'connector-node',

                    'sourceHandle' => 'out',

                    'targetHandle' => 'in',
                ],

                [
                    'id' => 'edge2',

                    'source' => 'connector-node',

                    'target' => 'output',

                    'sourceHandle' => 'out',

                    'targetHandle' => 'in',
                ],
            ],

            'settings' => [],
        ];

        $workflow = new Workflow;

        $workflow->forceFill([

            'id' => (string) Str::uuid(),

            'organization_id' => $organization->id,

            'created_by' => $user->id,

            'name' => 'Connector workflow',

            'status' => 'draft',

            'draft_definition' => $definition,

            'revision' => 1,

        ])->save();

        $version = new WorkflowVersion;

        $version->forceFill([

            'id' => (string) Str::uuid(),

            'workflow_id' => $workflow->id,

            'version' => 1,

            'definition' => $definition,

            'checksum' => hash(
                'sha256',
                json_encode($definition)
            ),

            'created_by' => $user->id,

            'published_at' => now(),

        ])->save();

        $workflow->forceFill([

            'status' => 'published',

            'published_version_id' => $version->id,

            'published_at' => now(),

        ])->save();

        $execution = app(ExecutionEngine::class)->start(

            $workflow,

            $user,

            ['text' => 'Test message'],

            (string) Str::uuid()

        )['execution'];

        $nodeExecution = NodeExecution::query()

            ->where(
                'execution_id',
                $execution->id
            )

            ->where(
                'node_key',
                'connector-node'
            )

            ->firstOrFail();

        $lease = (string) Str::uuid();

        $nodeExecution->forceFill([

            'status' => 'running',

            'attempts' => 1,

            'lease_token' => $lease,

            'lease_expires_at' => now()->addMinute(),

        ])->save();

        return [

            $node,

            new ExecutionContext(

                $execution->id,

                $nodeExecution->id,

                $lease
            ),
        ];
    }

    public function test_completed_connector_call_is_replayed(): void
    {
        [$node, $context] = $this->fixture();

        $transport = Mockery::mock(
            ConnectorTransport::class
        );

        $transport->shouldReceive('send')

            ->once()

            ->andReturn(

                new ConnectorResponse(

                    200,

                    '{"ok":true,"channel":"C0123456789","ts":"123.456"}'
                )
            );

        $runner = new ConnectorNodeRunner(

            app(ConnectionService::class),

            $transport
        );

        $first = $runner->executeWithContext(

            $node,

            ['text' => 'Test message'],

            $context
        );

        $second = $runner->executeWithContext(

            $node,

            ['text' => 'Test message'],

            $context
        );

        $this->assertSame(

            $first->value,

            $second->value
        );

        $this->assertDatabaseCount(

            'connector_calls',

            1
        );

        $this->assertDatabaseHas(

            'connector_calls',

            [

                'node_execution_id' => $context->nodeExecutionId,

                'status' => 'completed',
            ]
        );
    }

    public function test_unknown_connector_outcome_is_not_repeated(): void
    {
        [$node, $context] = $this->fixture();

        $transport = Mockery::mock(
            ConnectorTransport::class
        );

        $transport->shouldReceive('send')

            ->once()

            ->andThrow(

                new RuntimeException(
                    'Simulated connection interruption.'
                )
            );

        $runner = new ConnectorNodeRunner(

            app(ConnectionService::class),

            $transport
        );

        try {

            $runner->executeWithContext(

                $node,

                ['text' => 'Test message'],

                $context
            );

            $this->fail(
                'Ambiguous outcome should fail.'
            );

        } catch (RuntimeException) {

            $this->assertDatabaseHas(

                'connector_calls',

                [

                    'node_execution_id' => $context->nodeExecutionId,

                    'status' => 'unknown',
                ]
            );
        }

        $this->expectException(
            RuntimeException::class
        );

        $runner->executeWithContext(

            $node,

            ['text' => 'Test message'],

            $context
        );
    }
}
