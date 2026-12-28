<?php

namespace Tests\Feature;

use App\Models\HttpNodeCall;
use App\Models\NodeExecution;
use App\Services\Automation\Http\HttpRequestRunner;
use App\Services\Automation\Http\HttpTransport;
use App\Services\Execution\ExecutionContext;
use App\Services\Execution\ExecutionEngine;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Mockery;
use RuntimeException;

class HttpNodeIdempotencyTest extends AutomationTestCase
{
    private function runningHttpNode(): array
    {
        // Otherwise start() runs the node itself, with the real transport.
        Queue::fake();

        config([
            'automation.http.allowed_hosts' => [
                'api.example.com',
            ],
        ]);

        $node = [
            'id' => 'http',
            'type' => 'http',
            'position' => [
                'x' => 200,
                'y' => 0,
            ],
            'data' => [
                'label' => 'HTTP',
                'method' => 'POST',
                'url' => 'https://api.example.com/orders',
            ],
        ];

        [$user, , $workflow] = $this->publishedWorkflow(
            'manual',
            [$node]
        );

        $result = app(ExecutionEngine::class)->start(

            $workflow,

            $user,

            ['amount' => 100],

            (string) Str::uuid()
        );

        $execution = $result['execution'];

        $nodeExecution = NodeExecution::query()

            ->where('execution_id', $execution->id)

            ->where('node_key', 'http')

            ->firstOrFail();

        $lease = (string) Str::uuid();

        // Isolate ledger behavior from DAG scheduling.
        $nodeExecution->forceFill([

            'status' => 'running',

            'lease_token' => $lease,

            'lease_expires_at' => now()->addMinute(),

            'attempts' => 1,

        ])->save();

        $context = new ExecutionContext(
            $execution->id,
            $nodeExecution->id,
            $lease
        );

        return [
            $node,
            $context,
        ];
    }

    public function test_completed_external_request_is_replayed(): void
    {
        [$node, $context] =
            $this->runningHttpNode();

        $transport = Mockery::mock(
            HttpTransport::class
        );

        $transport->shouldReceive('send')
            ->once()
            ->andReturn([
                'status' => 201,
                'body' => [
                    'order_id' => 101,
                ],
            ]);

        $runner = new HttpRequestRunner(
            $transport
        );

        $first = $runner->executeWithContext(

            $node,

            ['amount' => 100],

            $context
        );

        $second = $runner->executeWithContext(

            $node,

            ['amount' => 100],

            $context
        );

        $this->assertSame(
            $first->value,
            $second->value
        );

        $this->assertDatabaseCount(
            'http_node_calls',
            1
        );

        $this->assertDatabaseHas(
            'http_node_calls',
            [
                'node_execution_id' => $context->nodeExecutionId,
                'status' => 'completed',
                'response_status' => 201,
            ]
        );
    }

    public function test_unknown_external_request_is_not_repeated(): void
    {
        [$node, $context] =
            $this->runningHttpNode();

        $transport = Mockery::mock(
            HttpTransport::class
        );

        $transport->shouldReceive('send')
            ->once()
            ->andThrow(
                new RuntimeException('Connection failed.')
            );

        $runner = new HttpRequestRunner(
            $transport
        );

        try {

            $runner->executeWithContext(
                $node,
                ['amount' => 100],
                $context
            );

            $this->fail(
                'Unknown outcome should fail the node.'
            );

        } catch (RuntimeException $exception) {

            $this->assertDatabaseHas(
                'http_node_calls',
                [
                    'node_execution_id' =>
                        $context->nodeExecutionId,

                    'status' => 'unknown',
                ]
            );
        }

        $this->expectException(
            RuntimeException::class
        );

        $runner->executeWithContext(

            $node,

            ['amount' => 100],

            $context
        );
    }
}
