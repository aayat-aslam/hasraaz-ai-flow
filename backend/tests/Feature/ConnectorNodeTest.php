<?php

namespace Tests\Feature;

use App\Exceptions\Execution\NodeFailedException;
use App\Models\ConnectorCall;
use App\Models\IntegrationConnection;
use App\Models\Workflow;
use App\Models\WorkflowVersion;
use App\Services\Connectors\Http\ConnectorResponse;
use App\Services\Connectors\Http\ConnectorTransport;
use App\Services\Execution\ExecutionEngine;
use App\Services\Execution\NodeRegistry;
use App\Services\OrganizationService;
use App\Services\Workflow\WorkflowService;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;

class ConnectorNodeTest extends AutomationTestCase
{
    private const SENT = '{"ok":true,"channel":"C123456","ts":"1.2"}';

    /**
     * A workflow with a Slack node that is not published yet.
     */
    private function slackWorkflow(array $connection = [], array $data = []): array
    {
        [$user, $organization, $workflow] = $this->publishedWorkflow('manual', [[
            'id' => 'slack',
            'type' => 'connector',
            'position' => ['x' => 200, 'y' => 0],
            'data' => [],
        ]]);

        if ($connection['other_organization'] ?? false) {
            $organization = app(OrganizationService::class)
                ->createForUser($user, 'Other');
        }

        unset($connection['other_organization']);

        $model = IntegrationConnection::create($connection + [
            'organization_id' => $organization->id,
            'created_by' => $user->id,
            'provider' => 'slack',
            'name' => 'Team Slack',
            'status' => 'active',
            'secrets' => ['access_token' => 'token'],
            'settings' => [],
            'scopes' => ['chat:write'],
        ]);

        $definition = $workflow->draft_definition;
        $definition['nodes'][1]['data'] = $data + [
            'label' => 'Notify',
            'connector_action' => 'slack.send_message',
            'connection_id' => $model->id,
            'parameters_json' => '{"channel_id":"C123456"}',
        ];
        $workflow->update(['draft_definition' => $definition]);

        return [$user, $workflow, $model];
    }

    private function publish(Workflow $workflow, int $userId): void
    {
        app(WorkflowService::class)->publish(
            $workflow,
            $userId,
            $workflow->revision
        );
    }

    /**
     * Publish and run it. The queue is "sync", so the run is done on return.
     */
    private function runSlack(
        ConnectorResponse|\Throwable|null $answer,
        array $input = ['text' => 'Hello']
    ): array {
        $this->mock(ConnectorTransport::class, function (MockInterface $mock) use ($answer) {
            $send = $mock->shouldReceive('send')->times($answer ? 1 : 0);
            $answer instanceof \Throwable
                ? $send->andThrow($answer)
                : $send->andReturn($answer);
        });
        $this->app->forgetInstance(NodeRegistry::class);

        [$user, $workflow] = $this->slackWorkflow();
        $this->publish($workflow, $user->id);

        $execution = app(ExecutionEngine::class)->start(
            $workflow->fresh(),
            $user,
            $input,
            (string) Str::uuid()
        )['execution'];

        return [
            $execution->nodes()->where('node_key', 'slack')->firstOrFail(),
            ConnectorCall::first(),
        ];
    }

    public function test_workflow_with_a_working_connection_can_be_published(): void
    {
        [$user, $workflow] = $this->slackWorkflow();

        $this->publish($workflow, $user->id);

        $this->assertSame(2, WorkflowVersion::count());
    }

    #[DataProvider('unusable')]
    public function test_unusable_connector_cannot_be_published(
        array $connection,
        array $data,
        string $message
    ): void {
        [$user, $workflow] = $this->slackWorkflow($connection, $data);

        try {
            $this->publish($workflow, $user->id);
            $this->fail('It was published.');
        } catch (ValidationException $exception) {
            $this->assertSame(
                "\"Notify\": {$message}",
                $exception->validator->errors()->first()
            );
        }

        $this->assertSame(1, WorkflowVersion::count());
    }

    public static function unusable(): array
    {
        $invalid = 'Invalid or unavailable connector configuration.';

        return [
            'other organization' => [['other_organization' => true], [], 'The selected connection was not found.'],
            'disconnected' => [['status' => 'disconnected'], [], 'The selected connection needs to be connected again.'],
            'other service' => [['provider' => 'gmail'], [], 'The selected connection is for a different service.'],
            'missing scope' => [['scopes' => []], [], 'The selected connection is missing a required permission.'],
            'no connection' => [[], ['connection_id' => null], $invalid],
            'unknown action' => [[], ['connector_action' => 'x.y'], 'Unknown connector action.'],
            'extra parameter' => [[], ['parameters_json' => '{"channel_id":"C123456","x":1}'], 'Unsupported connector parameters.'],
        ];
    }

    public function test_message_is_sent_once_and_recorded(): void
    {
        [$node, $call] = $this->runSlack(new ConnectorResponse(200, self::SENT));

        $this->assertSame('succeeded', $node->status);
        $this->assertSame('completed', $call->status);
        $this->assertTrue($node->output_data['value']['success']);
        $this->assertFalse(app(NodeRegistry::class)->safeToRepeat('connector'));
    }

    #[DataProvider('failures')]
    public function test_failure_is_recorded_and_explained(
        ConnectorResponse|\Throwable $answer,
        string $status,
        string $message
    ): void {
        [$node, $call] = $this->runSlack($answer);

        $this->assertSame('failed', $node->status);
        $this->assertSame($message, $node->error_message);
        $this->assertSame($status, $call->status);
        $this->assertNotNull($call->finished_at);
    }

    public static function failures(): array
    {
        $unsure = 'Slack sent an answer that could not be confirmed.';

        return [
            'refused by Slack' => [new ConnectorResponse(200, '{"ok":false,"error":"channel_not_found"}'), 'failed', 'Slack rejected the message: channel_not_found.'],
            'odd error text' => [new ConnectorResponse(200, '{"ok":false,"error":"<b>Secret 1</b>"}'), 'failed', 'Slack rejected the message.'],
            'Slack broke halfway' => [new ConnectorResponse(200, '{"ok":false,"error":"internal_error"}'), 'unknown', $unsure],
            'unreadable answer' => [new ConnectorResponse(200, 'oops'), 'unknown', $unsure],
            'client error' => [new ConnectorResponse(429, ''), 'failed', 'Slack returned status 429.'],
            'server error' => [new ConnectorResponse(503, ''), 'unknown', 'Slack returned status 503.'],
            'connection lost' => [new RuntimeException('secret detail'), 'unknown', 'Slack did not confirm the request, so it may or may not have gone through.'],
            'never sent' => [new NodeFailedException('Destination DNS resolution failed.'), 'failed', 'Destination DNS resolution failed.'],
        ];
    }

    public function test_missing_text_is_explained_and_nothing_is_sent(): void
    {
        [$node, $call] = $this->runSlack(null, ['other' => 'x']);

        $this->assertSame('The text field is required.', $node->error_message);
        $this->assertNull($call);
    }
}
