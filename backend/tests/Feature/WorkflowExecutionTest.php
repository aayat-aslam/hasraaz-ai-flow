<?php

namespace Tests\Feature;

use App\Contracts\Execution\NodeRunnerInterface;
use App\Exceptions\Execution\NodeFailedException;
use App\Exceptions\Execution\RetryableNodeException;
use App\Jobs\RunWorkflowNode;
use App\Models\NodeExecution;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\Role;
use App\Models\User;
use App\Models\Workflow;
use App\Models\WorkflowExecution;
use App\Models\WorkflowVersion;
use App\Services\Automation\Http\HttpTransport;
use App\Services\Automation\Predicate;
use App\Services\Execution\ExecutionEngine;
use App\Services\Execution\NodeRegistry;
use App\Services\Execution\NodeResult;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

/**
 * The test queue runs jobs immediately, so a started workflow has
 * finished when the request returns, unless the test calls Queue::fake().
 */
class WorkflowExecutionTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Organization $organization;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);

        [$this->user, $this->organization] = $this->createMember('main');

        $this->actingAs($this->user, 'api');
    }

    public function test_started_workflow_runs_to_the_end(): void
    {
        $workflow = $this->workflow(
            ['t' => 'trigger', 'n' => 'transform', 'o' => 'output'],
            [['t', 'n'], ['n', 'o']],
            ['expression' => 'customer.name']
        );

        $id = $this->start($workflow, ['customer' => ['name' => 'Sara']])
            ->assertAccepted()
            ->assertJsonPath('replayed', false)
            ->json('data.id');

        $this->getJson("/api/v1/executions/{$id}", $this->headers())
            ->assertOk()
            ->assertJsonPath('data.status', 'succeeded')
            ->assertJsonPath('data.output_data.output_node_ids', ['o'])
            ->assertJsonCount(3, 'data.nodes');

        $output = $this->node($id, 'o');

        $this->getJson(
            "/api/v1/executions/{$id}/nodes/{$output->id}",
            $this->headers()
        )
            ->assertOk()
            ->assertJsonPath('data.output', 'Sara');
    }

    public function test_input_is_kept_exactly_as_sent(): void
    {
        $input = ['text' => '  spaced ', 'empty' => '', 'none' => null];

        $id = $this->start($this->simpleWorkflow(), $input)
            ->assertAccepted()
            ->json('data.id');

        $this->assertEquals(
            $input,
            WorkflowExecution::find($id)->input_data
        );

        $this->assertEquals($input, $this->node($id, 'o')->output_data['value']);
    }

    #[DataProvider('invalidInputs')]
    public function test_invalid_input_is_rejected(
        array $input,
        string $message
    ): void {
        $this->start($this->simpleWorkflow(), $input)
            ->assertUnprocessable()
            ->assertJsonPath('errors.input.0', $message);

        $this->assertDatabaseCount('workflow_executions', 0);
    }

    public static function invalidInputs(): array
    {
        $deep = [];

        for ($i = 0; $i < 120; $i++) {
            $deep = ['a' => $deep];
        }

        $null = 'Input contains a null character, which is not allowed.';

        return [
            'null character in value' => [['a' => ['b' => "x\0y"]], $null],
            'null character in key' => [["x\0y" => 1], $null],
            'too large' => [['a' => str_repeat('x', 65536)], 'Input exceeds 64 KiB.'],
            'too deep' => [$deep, 'Input must be valid JSON, at most 100 levels deep.'],
        ];
    }

    public function test_same_key_does_not_start_a_second_run(): void
    {
        $workflow = $this->simpleWorkflow();
        $key = (string) Str::uuid();

        $first = $this->start($workflow, ['a' => 1, 'b' => 2], $key)
            ->assertAccepted();

        // The order of the keys does not matter.
        $this->start($workflow, ['b' => 2, 'a' => 1], $key)
            ->assertOk()
            ->assertJsonPath('replayed', true)
            ->assertJsonPath('data.id', $first->json('data.id'));

        $this->start($workflow, ['a' => 2], $key)->assertConflict();

        $this->assertDatabaseCount('workflow_executions', 1);
    }

    public function test_run_must_match_the_published_trigger_type(): void
    {
        $webhook = $this->workflow(
            ['n' => 'trigger', 'o' => 'output'],
            [['n', 'o']],
            ['mode' => 'webhook']
        );
        $mismatch = 'Workflow trigger type does not match its published definition.';
        $key = (string) Str::uuid();

        $this->start($webhook)
            ->assertConflict()
            ->assertJsonPath('message', $mismatch);

        $this->assertConflictMessage(
            $mismatch,
            fn () => $this->engineStart($this->simpleWorkflow(), $key, 'webhook')
        );
        $this->assertDatabaseCount('workflow_executions', 0);

        $execution = $this->engineStart($webhook, $key, 'webhook')['execution'];

        $this->assertSame('webhook', $execution->fresh()->trigger_type);
        $this->assertSame('succeeded', $execution->fresh()->status);
    }

    public function test_idempotency_key_belongs_to_one_trigger_type(): void
    {
        $workflow = $this->simpleWorkflow();
        $key = (string) Str::uuid();
        $first = $this->engineStart($workflow, $key)['execution'];

        $this->assertSame('manual', $first->trigger_type);
        $this->assertTrue($this->engineStart($workflow, $key)['replayed']);

        $this->assertConflictMessage(
            'Idempotency key belongs to a different trigger type.',
            fn () => $this->engineStart($workflow, $key, 'schedule')
        );
        $this->assertDatabaseCount('workflow_executions', 1);
    }

    public function test_idempotency_key_is_required(): void
    {
        $workflow = $this->simpleWorkflow();

        $this->postJson(
            "/api/v1/workflows/{$workflow->id}/executions",
            ['input' => []],
            $this->headers()
        )->assertJsonValidationErrors('idempotency_key');
    }

    public function test_unpublished_workflow_cannot_run(): void
    {
        $workflow = $this->simpleWorkflow();
        $workflow->update(['published_version_id' => null]);

        $this->start($workflow)->assertJsonValidationErrors('workflow');
    }

    #[DataProvider('conditions')]
    public function test_condition_follows_one_branch(
        string $operator,
        array $input,
        bool $expected
    ): void {
        $workflow = $this->workflow(
            ['t' => 'trigger', 'n' => 'condition', 'yes' => 'output', 'no' => 'output'],
            [['t', 'n'], ['n', 'yes', 'true'], ['n', 'no', 'false']],
            ['field' => 'v', 'operator' => $operator, 'value' => 'ok']
        );

        $id = $this->start($workflow, $input)->json('data.id');

        $this->assertSame('succeeded', WorkflowExecution::find($id)->status);
        $this->assertSame($expected ? 'succeeded' : 'skipped', $this->node($id, 'yes')->status);
        $this->assertSame($expected ? 'skipped' : 'succeeded', $this->node($id, 'no')->status);
    }

    public static function conditions(): array
    {
        return [
            'equals' => ['equals', ['v' => 'ok'], true],
            'equals, other value' => ['equals', ['v' => 'no'], false],
            'not equals' => ['not_equals', ['v' => 'no'], true],
            'contains' => ['contains', ['v' => 'all ok here'], true],
            'contains, other value' => ['contains', ['v' => 'no'], false],
            'exists' => ['exists', ['v' => null], true],
            'exists, missing' => ['exists', ['w' => 1], false],
        ];
    }

    public function test_condition_tells_which_rules_matched(): void
    {
        $id = $this->start($this->workflow(
            ['t' => 'trigger', 'n' => 'condition', 'm' => 'transform', 'yes' => 'output', 'no' => 'output'],
            [['t', 'n'], ['n', 'm', 'true'], ['m', 'yes'], ['n', 'no', 'false']],
            [
                'input_mapping' => '{"message":"body.text"}',
                'rules_json' => json_encode([
                    ['field' => 'message', 'operator' => 'contains', 'value' => 'ok'],
                    ['field' => 'total', 'operator' => 'gt', 'value' => 5],
                ]),
            ],
            ['label' => 'Send email', 'expression' => '$']
        ), ['body' => ['text' => 'all ok']])->assertAccepted()->json('data.id');

        $path = "/api/v1/executions/{$id}/nodes/";

        $this->getJson($path.$this->node($id, 'n')->id, $this->headers())
            ->assertOk()
            ->assertJsonPath('data.condition', [
                'met' => false,
                'mode' => 'all',
                'rules' => [
                    ['field' => 'message', 'operator' => 'contains', 'value' => 'ok', 'found' => true, 'met' => true],
                    ['field' => 'total', 'operator' => 'gt', 'value' => 5, 'found' => false, 'met' => false],
                ],
                'next' => ['Output'],
                'skipped' => ['Send email'],
            ]);

        $this->getJson($path.$this->node($id, 't')->id, $this->headers())
            ->assertOk()
            ->assertJsonPath('data.condition', null);
    }

    public function test_condition_does_not_call_a_node_skipped_that_ran(): void
    {
        // The merge follows both branches.
        $id = $this->start($this->workflow(
            ['t' => 'trigger', 'n' => 'condition', 'm' => 'merge', 'o' => 'output'],
            [['t', 'n'], ['n', 'm', 'true'], ['n', 'm', 'false'], ['m', 'o']],
            ['field' => 'v', 'operator' => 'equals', 'value' => 'ok']
        ), ['v' => 'no'])->assertAccepted()->json('data.id');

        $this->getJson(
            "/api/v1/executions/{$id}/nodes/{$this->node($id, 'n')->id}",
            $this->headers()
        )
            ->assertOk()
            ->assertJsonPath('data.condition.next', ['Merge'])
            ->assertJsonPath('data.condition.skipped', []);
    }

    #[DataProvider('conditions')]
    public function test_condition_outcome_agrees_with_the_branch(
        string $operator,
        array $input,
        bool $expected
    ): void {
        $id = $this->start($this->workflow(
            ['t' => 'trigger', 'n' => 'condition', 'yes' => 'output', 'no' => 'output'],
            [['t', 'n'], ['n', 'yes', 'true'], ['n', 'no', 'false']],
            ['field' => 'v', 'operator' => $operator, 'value' => 'ok']
        ), $input)->json('data.id');

        $this->getJson(
            "/api/v1/executions/{$id}/nodes/{$this->node($id, 'n')->id}",
            $this->headers()
        )
            ->assertOk()
            ->assertJsonPath('data.condition.met', $expected)
            ->assertJsonPath('data.condition.rules.0.met', $expected);
    }

    /**
     * Condition values are typed as text in the editor.
     */
    #[DataProvider('textValues')]
    public function test_condition_text_matches_numbers_and_booleans(
        string $operator,
        string $value,
        mixed $actual,
        bool $expected
    ): void {
        $this->assertSame($expected, Predicate::evaluate(
            ['v' => $actual],
            ['field' => 'v', 'operator' => $operator, 'value' => $value]
        ));
    }

    public static function textValues(): array
    {
        return [
            'number' => ['equals', '5', 5, true],
            'boolean' => ['equals', 'true', true, true],
            'same number is not different' => ['not_equals', '5', 5, false],
            'part of a number' => ['contains', '2', 123, true],
            'greater number' => ['gt', '5', 7, true],
            'not a greater number' => ['gt', '5', 5, false],
            'list' => ['not_equals', '5', [5], false],
        ];
    }

    #[DataProvider('switchValues')]
    public function test_switch_follows_one_branch(
        string $status,
        string $followed
    ): void {
        $workflow = $this->workflow(
            ['t' => 'trigger', 'n' => 'switch', 'paid' => 'output', 'late' => 'output', 'other' => 'output'],
            [['t', 'n'], ['n', 'paid', 'case-paid'], ['n', 'late', 'case-late'], ['n', 'other', 'default']],
            [
                'switch_field' => 'status',
                'cases_json' => '[{"id":"paid","value":"PAID"},{"id":"late","value":"LATE"}]',
            ]
        );

        $id = $this->start($workflow, ['status' => $status])
            ->assertAccepted()
            ->json('data.id');

        foreach (['paid', 'late', 'other'] as $key) {
            $this->assertSame(
                $key === $followed ? 'succeeded' : 'skipped',
                $this->node($id, $key)->status,
                $key
            );
        }
    }

    public static function switchValues(): array
    {
        return [
            'first case' => ['PAID', 'paid'],
            'second case' => ['LATE', 'late'],
            'no match' => ['NEW', 'other'],
        ];
    }

    #[DataProvider('collectionNodes')]
    public function test_collection_nodes_run(
        string $type,
        array $data,
        array $expected
    ): void {
        $workflow = $this->workflow(
            ['t' => 'trigger', 'n' => $type, 'm' => 'merge', 'o' => 'output'],
            [['t', 'n'], ['n', 'm'], ['m', 'o']],
            ['collection_field' => 'items'] + $data
        );

        $id = $this->start($workflow, ['items' => [['v' => 1], ['v' => 5]]])
            ->assertAccepted()
            ->json('data.id');

        // A merge names its parents, even when there is only one.
        $this->assertEquals(
            ['n' => $expected],
            $this->node($id, 'o')->output_data['value']
        );
    }

    public static function collectionNodes(): array
    {
        return [
            'loop' => ['loop', ['item_field' => 'v'], [1, 5]],
            'filter' => [
                'filter',
                ['rules_json' => '[{"field":"v","operator":"gt","value":2}]'],
                [['v' => 5]],
            ],
        ];
    }

    public function test_mappings_change_the_data_but_not_the_branch(): void
    {
        $workflow = $this->workflow(
            ['t' => 'trigger', 'n' => 'condition', 'yes' => 'output', 'no' => 'output'],
            [['t', 'n'], ['n', 'yes', 'true'], ['n', 'no', 'false']],
            [
                'field' => 'state',
                'operator' => 'equals',
                'value' => 'ok',
                'input_mapping' => '{"state":"order.status","id":"order.id"}',
                'output_mapping' => '{"order_id":"id"}',
            ]
        );

        $id = $this->start($workflow, ['order' => ['id' => 7, 'status' => 'ok']])
            ->assertAccepted()
            ->json('data.id');

        $this->assertSame(['order_id' => 7], $this->node($id, 'yes')->output_data['value']);
        $this->assertSame('true', $this->node($id, 'n')->branch);
        $this->assertSame('skipped', $this->node($id, 'no')->status);
    }

    #[DataProvider('badMappings')]
    public function test_bad_mapping_fails_with_the_cause(
        array $mapping,
        string $message
    ): void {
        $workflow = $this->workflow(
            ['t' => 'trigger', 'n' => 'transform', 'o' => 'output'],
            [['t', 'n'], ['n', 'o']],
            ['expression' => '$'] + $mapping
        );

        $id = $this->start($workflow, ['v' => str_repeat('x', 40000)])
            ->assertAccepted()
            ->json('data.id');

        $this->assertSame('failed', $this->node($id, 'n')->status);
        $this->assertSame($message, $this->node($id, 'n')->error_message);
        $this->assertSame(1, $this->node($id, 'n')->attempts);
    }

    public static function badMappings(): array
    {
        $twice = '{"a":"v","b":"v"}';

        return [
            'missing input field' => [['input_mapping' => '{"a":"w"}'], 'Mapping field "w" is missing.'],
            'missing output field' => [['output_mapping' => '{"a":"w"}'], 'Mapping field "w" is missing.'],
            'input too large' => [['input_mapping' => $twice], 'Mapped node input exceeds 64 KiB.'],
            'output too large' => [['output_mapping' => $twice], 'Node output exceeds 64 KiB.'],
        ];
    }

    public function test_delay_waits_once_before_continuing(): void
    {
        $this->freezeSecond();

        $workflow = $this->workflow(
            ['t' => 'trigger', 'n' => 'delay', 'o' => 'output'],
            [['t', 'n'], ['n', 'o']],
            ['seconds' => 60]
        );

        $id = $this->start($workflow, ['a' => 1])
            ->assertAccepted()
            ->json('data.id');

        $due = now()->addSeconds(60);

        // Neither the dispatcher nor an early job moves or skips the wait.
        $this->travel(59)->seconds();
        $this->artisan('workflow:dispatch');
        app(ExecutionEngine::class)->executeNode($this->node($id, 'n')->id);

        $this->assertSame('ready', $this->node($id, 'n')->status);
        $this->assertTrue($due->equalTo($this->node($id, 'n')->available_at));
        $this->assertSame('pending', $this->node($id, 'o')->status);

        $this->travel(1)->seconds();
        $this->artisan('workflow:dispatch');

        $this->assertSame('succeeded', WorkflowExecution::find($id)->status);
        $this->assertSame(['a' => 1], $this->node($id, 'o')->output_data['value']);
    }

    public function test_retried_delay_does_not_wait_again(): void
    {
        $this->freezeSecond();

        $workflow = $this->workflow(
            ['t' => 'trigger', 'n' => 'delay', 'o' => 'output'],
            [['t', 'n'], ['n', 'o']],
            ['seconds' => 600]
        );

        $id = $this->start($workflow, [])->assertAccepted()->json('data.id');

        // The worker died after the wait was over.
        $this->node($id, 'n')->update([
            'status' => 'running',
            'attempts' => 1,
            'lease_token' => (string) Str::uuid(),
            'lease_expires_at' => now()->subSecond(),
        ]);

        $this->artisan('workflow:dispatch');
        $this->assertSame('retry_wait', $this->node($id, 'n')->status);

        $this->travel(5)->seconds();
        $this->artisan('workflow:dispatch');

        $this->assertSame('succeeded', WorkflowExecution::find($id)->status);
    }

    #[DataProvider('httpFailures')]
    public function test_http_failure_names_the_cause(
        array|\Exception $outcome,
        string $message,
        string $status
    ): void {
        config(['automation.http.allowed_hosts' => ['api.example.com']]);

        $send = $this->mock(HttpTransport::class)->shouldReceive('send')->once();
        $outcome instanceof \Exception
            ? $send->andThrow($outcome)
            : $send->andReturn($outcome);

        $this->app->forgetInstance(NodeRegistry::class);

        $id = $this->start($this->workflow(
            ['t' => 'trigger', 'n' => 'http', 'o' => 'output'],
            [['t', 'n'], ['n', 'o']],
            ['method' => 'POST', 'url' => 'https://api.example.com/orders']
        ))->assertAccepted()->json('data.id');

        $this->assertSame($message, $this->node($id, 'n')->error_message);
        $this->assertDatabaseHas('http_node_calls', ['status' => $status]);
    }

    public static function httpFailures(): array
    {
        return [
            'error status' => [['status' => 503, 'body' => null], 'External HTTP request returned status 503.', 'failed'],
            'not sent' => [new NodeFailedException('HTTP request body is too large.'), 'HTTP request body is too large.', 'failed'],
            'lost' => [new \RuntimeException('secret detail'), 'External HTTP request outcome is unknown.', 'unknown'],
        ];
    }

    public function test_http_node_sends_once_and_records_the_call(): void
    {
        config(['automation.http.allowed_hosts' => ['api.example.com']]);

        $this->mock(HttpTransport::class)
            ->shouldReceive('send')
            ->once()
            ->andReturn(['status' => 200, 'body' => ['ok' => true]]);

        // Seeding already built the registry, with the real transport.
        $this->app->forgetInstance(NodeRegistry::class);

        $workflow = $this->workflow(
            ['t' => 'trigger', 'n' => 'http', 'o' => 'output'],
            [['t', 'n'], ['n', 'o']],
            ['method' => 'POST', 'url' => 'https://api.example.com/orders']
        );

        $id = $this->start($workflow, ['a' => 1])
            ->assertAccepted()
            ->json('data.id');

        $this->assertSame(
            ['ok' => true],
            $this->node($id, 'o')->output_data['value']['body']
        );

        $this->assertDatabaseHas('http_node_calls', [
            'node_execution_id' => $this->node($id, 'n')->id,
            'destination_host' => 'api.example.com',
            'status' => 'completed',
        ]);
    }

    public function test_join_waits_for_and_combines_both_parents(): void
    {
        $workflow = $this->workflow(
            ['t' => 'trigger', 'n' => 'transform', 'm' => 'transform', 'o' => 'output'],
            [['t', 'n'], ['t', 'm'], ['n', 'o'], ['m', 'o']],
            ['expression' => 'v'],
            ['expression' => 'w']
        );

        $id = $this->start($workflow, ['v' => 1, 'w' => 2])->json('data.id');

        $this->assertEquals(
            ['n' => 1, 'm' => 2],
            $this->node($id, 'o')->output_data['value']
        );
        $this->assertSame(1, $this->node($id, 'o')->attempts);
    }

    public function test_failure_names_the_node_and_the_cause(): void
    {
        $workflow = $this->workflow(
            ['t' => 'trigger', 'n' => 'transform', 'o' => 'output'],
            [['t', 'n'], ['n', 'o']],
            ['label' => 'Get name', 'expression' => 'name']
        );

        $id = $this->start($workflow, ['a' => 1])->json('data.id');

        $cause = 'The field "name" was not found in the node\'s input.';

        $execution = WorkflowExecution::find($id);

        $this->assertSame('failed', $execution->status);
        $this->assertSame("\"Get name\": {$cause}", $execution->error_message);
        $this->assertSame($cause, $this->node($id, 'n')->error_message);
        $this->assertSame(1, $this->node($id, 'n')->attempts);
        $this->assertSame('cancelled', $this->node($id, 'o')->status);
    }

    public function test_unexpected_errors_do_not_leak_details(): void
    {
        $this->transformThrows(new \RuntimeException('secret detail'));

        $id = $this->start($this->transformWorkflow())->json('data.id');

        $this->assertSame(
            '"Transform": Node execution failed.',
            WorkflowExecution::find($id)->error_message
        );
    }

    public function test_temporary_failure_is_retried_three_times(): void
    {
        $this->transformThrows(new RetryableNodeException('busy'));

        $id = $this->start($this->transformWorkflow())->json('data.id');

        $this->assertSame('retry_wait', $this->node($id, 'n')->status);

        // Not due yet, so nothing happens.
        $this->artisan('workflow:dispatch');
        $this->assertSame(1, $this->node($id, 'n')->attempts);

        $this->travel(6)->seconds();
        $this->artisan('workflow:dispatch');
        $this->assertSame('retry_wait', $this->node($id, 'n')->status);
        $this->assertSame(2, $this->node($id, 'n')->attempts);

        $this->travel(11)->seconds();
        $this->artisan('workflow:dispatch');
        $this->assertSame('failed', $this->node($id, 'n')->status);
        $this->assertSame(3, $this->node($id, 'n')->attempts);
        $this->assertSame('failed', WorkflowExecution::find($id)->status);
    }

    public function test_node_is_recovered_after_its_worker_dies(): void
    {
        Queue::fake();

        $id = $this->start($this->simpleWorkflow())->json('data.id');

        $trigger = $this->node($id, 't');
        $trigger->update([
            'status' => 'running',
            'attempts' => 1,
            'lease_token' => (string) Str::uuid(),
            'lease_expires_at' => now()->addSeconds(70),
        ]);

        $engine = app(ExecutionEngine::class);

        // Another worker cannot take it while the lease is valid.
        $engine->executeNode($trigger->id);
        $this->assertSame('running', $trigger->fresh()->status);

        $this->travel(71)->seconds();
        $engine->executeNode($trigger->id);
        $this->assertSame('retry_wait', $trigger->fresh()->status);

        $this->travel(6)->seconds();
        $engine->executeNode($trigger->id);
        $this->assertSame('succeeded', $trigger->fresh()->status);
        $this->assertSame(2, $trigger->fresh()->attempts);
    }

    public function test_unsafe_node_is_not_repeated_after_its_worker_dies(): void
    {
        $calls = 0;
        $this->transformRuns(function () use (&$calls) {
            $calls++;
        }, safeToRepeat: false);

        $node = $this->abandonedTransform();

        $this->travel(ExecutionEngine::LEASE_SECONDS + 1)->seconds();

        $engine = app(ExecutionEngine::class);
        $engine->executeNode($node->id);
        $engine->executeNode($node->id);

        $this->assertSame(0, $calls);
        $this->assertSame('failed', $node->fresh()->status);
        $this->assertStringContainsString(
            'may already have happened, so it was not repeated',
            $node->fresh()->error_message
        );
        $this->assertSame('failed', $node->execution->fresh()->status);
    }

    #[DataProvider('repeatSafety')]
    public function test_cancelling_says_when_an_action_may_have_happened(
        bool $safe,
        ?string $message
    ): void {
        $this->transformRuns(fn () => 1, $safe);

        $node = $this->abandonedTransform();

        $this->postJson(
            "/api/v1/executions/{$node->execution_id}/cancel",
            [],
            $this->headers()
        )->assertOk();

        $this->assertSame('cancelled', $node->fresh()->status);
        $this->assertSame($message, $node->fresh()->error_message);
        $this->assertNull($this->node($node->execution_id, 'o')->error_message);
    }

    public static function repeatSafety(): array
    {
        return [
            'safe' => [true, null],
            'unsafe' => [false, 'Stopped while running. Its action may already have happened.'],
        ];
    }

    public function test_result_after_cancellation_is_ignored(): void
    {
        $this->transformRuns(function (string $nodeId) {
            app(ExecutionEngine::class)->cancel(
                NodeExecution::find($nodeId)->execution
            );

            return 'late';
        });

        $id = $this->start($this->transformWorkflow())->json('data.id');

        $this->assertSame('cancelled', WorkflowExecution::find($id)->status);
        $this->assertSame('cancelled', $this->node($id, 'n')->status);
        $this->assertNull($this->node($id, 'n')->output_data);
        $this->assertSame('cancelled', $this->node($id, 'o')->status);
    }

    public function test_late_result_is_kept_if_nobody_recovered_the_node(): void
    {
        $this->transformRuns(function () {
            $this->travel(ExecutionEngine::LEASE_SECONDS + 1)->seconds();

            return 'late';
        });

        $id = $this->start($this->transformWorkflow())->json('data.id');

        $this->assertSame('late', $this->node($id, 'n')->output_data['value']);
        $this->assertSame('succeeded', WorkflowExecution::find($id)->status);
    }

    public function test_late_result_is_ignored_once_the_node_was_recovered(): void
    {
        $this->transformRuns(function (string $nodeId) {
            $this->travel(ExecutionEngine::LEASE_SECONDS + 1)->seconds();
            app(ExecutionEngine::class)->executeNode($nodeId);

            return 'late';
        });

        $id = $this->start($this->transformWorkflow())->json('data.id');

        $this->assertSame('retry_wait', $this->node($id, 'n')->status);
        $this->assertNull($this->node($id, 'n')->output_data);
    }

    public function test_idempotency_key_is_the_same_on_every_attempt(): void
    {
        $keys = [];
        $this->transformRuns(function (string $key) use (&$keys) {
            $keys[] = $key;

            if (count($keys) === 1) {
                throw new RetryableNodeException('busy');
            }
        });

        $workflow = $this->transformWorkflow();
        $this->start($workflow);
        $this->travel(6)->seconds();
        $this->artisan('workflow:dispatch');
        $this->start($workflow);

        $this->assertCount(3, $keys);
        $this->assertSame($keys[0], $keys[1]);
        $this->assertNotSame($keys[0], $keys[2]);
    }

    public function test_output_that_cannot_be_stored_fails_without_a_retry(): void
    {
        $this->transformRuns(fn () => "x\0y");

        $id = $this->start($this->transformWorkflow())->json('data.id');

        $this->assertSame('failed', $this->node($id, 'n')->status);
        $this->assertSame(1, $this->node($id, 'n')->attempts);
        $this->assertSame(
            'Node output contains a null character, which is not allowed.',
            $this->node($id, 'n')->error_message
        );
    }

    #[DataProvider('dispatchable')]
    public function test_dispatcher_only_queues_nodes_that_are_due(
        string $status,
        ?int $available,
        ?int $lease,
        bool $queued
    ): void {
        $node = $this->abandonedTransform();
        $node->update([
            'status' => $status,
            'available_at' => $available === null ? null : now()->addSeconds($available),
            'lease_expires_at' => $lease === null ? null : now()->addSeconds($lease),
        ]);

        // Forget the jobs queued while the run was started.
        Queue::fake();
        $this->artisan('workflow:dispatch');

        Queue::assertPushed(RunWorkflowNode::class, $queued ? 1 : 0);
    }

    public static function dispatchable(): array
    {
        return [
            'ready, no time' => ['ready', null, null, true],
            'ready, due' => ['ready', -1, null, true],
            'ready, later' => ['ready', 60, null, false],
            'retry, due' => ['retry_wait', -1, null, true],
            'retry, later' => ['retry_wait', 60, null, false],
            'running, lease over' => ['running', null, -1, true],
            'running, lease active' => ['running', null, 60, false],
            'pending' => ['pending', null, null, false],
        ];
    }

    public function test_waiting_nodes_do_not_hold_back_recovery(): void
    {
        $node = $this->abandonedTransform();

        for ($i = 0; $i < 200; $i++) {
            $node->execution->nodes()->create([
                'node_key' => "waiting-{$i}",
                'node_type' => 'transform',
                'status' => 'ready',
                'available_at' => now()->subHour(),
            ]);
        }

        $this->travel(ExecutionEngine::LEASE_SECONDS + 1)->seconds();
        $this->artisan('workflow:dispatch');

        Queue::assertPushed(
            RunWorkflowNode::class,
            fn ($job) => $job->nodeId === $node->id
        );
    }

    public function test_worker_stops_before_its_node_can_be_recovered(): void
    {
        $job = new RunWorkflowNode('id');

        $this->assertTrue($job->failOnTimeout);
        $this->assertLessThan(ExecutionEngine::LEASE_SECONDS, $job->timeout);
        $this->assertLessThan(
            config('queue.connections.redis.retry_after'),
            $job->timeout
        );

        // Time to save the answer after the longest AI request.
        $this->assertLessThanOrEqual(
            $job->timeout - 10,
            config('ai.http_timeout')
        );
    }

    public function test_ready_nodes_are_queued_without_the_scheduler(): void
    {
        Queue::fake();

        $id = $this->start($this->simpleWorkflow())->json('data.id');

        $trigger = $this->node($id, 't');
        $output = $this->node($id, 'o');

        Queue::assertPushedOn(
            'workflow',
            RunWorkflowNode::class,
            fn ($job) => $job->nodeId === $trigger->id
        );
        Queue::assertPushed(RunWorkflowNode::class, 1);

        app(ExecutionEngine::class)->executeNode($trigger->id);

        Queue::assertPushed(
            RunWorkflowNode::class,
            fn ($job) => $job->nodeId === $output->id
        );
    }

    public function test_run_starts_even_if_the_queue_is_down(): void
    {
        Queue::shouldReceive('connection')
            ->andThrow(new \RuntimeException('Queue is down.'));

        $id = $this->start($this->simpleWorkflow())
            ->assertAccepted()
            ->json('data.id');

        $this->assertSame('ready', $this->node($id, 't')->status);
    }

    public function test_run_can_be_cancelled(): void
    {
        Queue::fake();

        $id = $this->start($this->simpleWorkflow())->json('data.id');

        $this->postJson("/api/v1/executions/{$id}/cancel", [], $this->headers())
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled');

        $trigger = $this->node($id, 't');
        app(ExecutionEngine::class)->executeNode($trigger->id);

        $this->assertSame('cancelled', $trigger->fresh()->status);
    }

    public function test_run_of_an_archived_workflow_can_be_opened_and_cancelled(): void
    {
        Queue::fake();

        $workflow = $this->simpleWorkflow();
        $id = $this->start($workflow)->json('data.id');

        $this->deleteJson("/api/v1/workflows/{$workflow->id}", [], $this->headers())
            ->assertOk();

        $this->getJson("/api/v1/executions/{$id}", $this->headers())
            ->assertOk();

        $this->postJson("/api/v1/executions/{$id}/cancel", [], $this->headers())
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled');

        $this->start($workflow)->assertNotFound();
    }

    public function test_viewer_can_see_but_not_start_or_cancel(): void
    {
        Queue::fake();

        $workflow = $this->simpleWorkflow();
        $id = $this->start($workflow)->json('data.id');

        $this->user->memberships()->update([
            'role_id' => Role::where('slug', 'viewer')->value('id'),
        ]);

        $this->getJson("/api/v1/executions/{$id}", $this->headers())->assertOk();
        $this->start($workflow)->assertForbidden();
        $this->postJson("/api/v1/executions/{$id}/cancel", [], $this->headers())
            ->assertForbidden();
    }

    public function test_other_organizations_cannot_reach_a_run(): void
    {
        $workflow = $this->simpleWorkflow();
        $id = $this->start($workflow)->json('data.id');
        $nodeId = $this->node($id, 't')->id;

        [$user, $this->organization] = $this->createMember('other');
        $this->actingAs($user, 'api');

        $this->getJson("/api/v1/executions/{$id}", $this->headers())->assertNotFound();
        $this->getJson("/api/v1/executions/{$id}/nodes/{$nodeId}", $this->headers())->assertNotFound();
        $this->postJson("/api/v1/executions/{$id}/cancel", [], $this->headers())->assertNotFound();
        $this->start($workflow)->assertNotFound();
        $this->getJson('/api/v1/executions', $this->headers())
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_runs_can_be_filtered(): void
    {
        $workflow = $this->simpleWorkflow();
        $this->start($workflow);
        $this->start($this->simpleWorkflow());

        $this->getJson("/api/v1/executions?workflow_id={$workflow->id}", $this->headers())
            ->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/executions?status=succeeded', $this->headers())
            ->assertJsonCount(2, 'data');
        $this->getJson('/api/v1/executions?status=failed', $this->headers())
            ->assertJsonCount(0, 'data');
    }

    private function createMember(string $slug): array
    {
        $user = User::factory()->create();

        $organization = Organization::create([
            'name' => $slug,
            'slug' => $slug,
            'owner_id' => $user->id,
            'status' => 'active',
        ]);

        OrganizationMember::create([
            'organization_id' => $organization->id,
            'user_id' => $user->id,
            'role_id' => Role::where('slug', 'admin')->value('id'),
            'status' => 'active',
            'joined_at' => now(),
        ]);

        return [$user, $organization];
    }

    private function headers(): array
    {
        return ['X-Organization-Id' => $this->organization->id];
    }

    private function start(
        Workflow $workflow,
        array $input = ['v' => 1],
        ?string $key = null
    ): TestResponse {
        return $this->postJson(
            "/api/v1/workflows/{$workflow->id}/executions",
            ['input' => $input],
            $this->headers() + ['Idempotency-Key' => $key ?? (string) Str::uuid()]
        );
    }

    /**
     * Start a run without the API, which only starts manual runs.
     */
    private function engineStart(
        Workflow $workflow,
        string $key,
        string ...$triggerType
    ): array {
        return app(ExecutionEngine::class)
            ->start($workflow, $this->user, ['v' => 1], $key, ...$triggerType);
    }

    private function assertConflictMessage(string $message, callable $action): void
    {
        try {
            $action();
        } catch (HttpException $exception) {
            $this->assertSame(409, $exception->getStatusCode());
            $this->assertSame($message, $exception->getMessage());

            return;
        }

        $this->fail('The run was not rejected.');
    }

    private function node(string $executionId, string $key): NodeExecution
    {
        return NodeExecution::query()
            ->where('execution_id', $executionId)
            ->where('node_key', $key)
            ->firstOrFail();
    }

    private function transformThrows(\Throwable $exception): void
    {
        $this->transformRuns(fn () => throw $exception);
    }

    /**
     * Replace the transform runner with a callback that is given the
     * idempotency key.
     */
    private function transformRuns(
        \Closure $callback,
        bool $safeToRepeat = true
    ): void {
        app(NodeRegistry::class)->register(
            'transform',
            new class($callback, $safeToRepeat) implements NodeRunnerInterface
            {
                public function __construct(
                    private \Closure $callback,
                    private bool $safe
                ) {}

                public function execute(
                    array $node,
                    mixed $input,
                    string $idempotencyKey
                ): NodeResult {
                    return new NodeResult(
                        ($this->callback)($idempotencyKey)
                    );
                }

                public function safeToRepeat(): bool
                {
                    return $this->safe;
                }
            }
        );
    }

    /**
     * Start a run and leave its transform node as if a worker had
     * claimed it and then died.
     */
    private function abandonedTransform(): NodeExecution
    {
        Queue::fake();

        $id = $this->start($this->transformWorkflow())->json('data.id');

        app(ExecutionEngine::class)->executeNode($this->node($id, 't')->id);

        $node = $this->node($id, 'n');
        $node->update([
            'status' => 'running',
            'attempts' => 1,
            'lease_token' => (string) Str::uuid(),
            'lease_expires_at' => now()->addSeconds(
                ExecutionEngine::LEASE_SECONDS
            ),
        ]);

        return $node;
    }

    private function simpleWorkflow(): Workflow
    {
        return $this->workflow(
            ['t' => 'trigger', 'o' => 'output'],
            [['t', 'o']]
        );
    }

    private function transformWorkflow(): Workflow
    {
        return $this->workflow(
            ['t' => 'trigger', 'n' => 'transform', 'o' => 'output'],
            [['t', 'n'], ['n', 'o']],
            ['expression' => 'v']
        );
    }

    /**
     * Create a published workflow from [id => type] and
     * [source, target, handle]. $n and $m are the data of those nodes.
     */
    private function workflow(
        array $nodes,
        array $edges,
        array $n = [],
        array $m = []
    ): Workflow {
        $definition = [
            'nodes' => collect($nodes)->map(fn ($type, $id) => [
                'id' => $id,
                'type' => $type,
                'position' => ['x' => 0, 'y' => 0],
                'data' => ['n' => $n, 'm' => $m][$id] ?? [],
            ])->values()->all(),
            'edges' => collect($edges)->map(fn ($edge, $index) => [
                'id' => "edge-{$index}",
                'source' => $edge[0],
                'target' => $edge[1],
                'sourceHandle' => $edge[2] ?? null,
            ])->all(),
            'settings' => [],
        ];

        $workflow = Workflow::create([
            'organization_id' => $this->organization->id,
            'created_by' => $this->user->id,
            'name' => (string) Str::uuid(),
            'status' => 'published',
            'draft_definition' => $definition,
        ]);

        $version = WorkflowVersion::create([
            'workflow_id' => $workflow->id,
            'version' => 1,
            'definition' => $definition,
            'checksum' => hash('sha256', json_encode($definition)),
            'created_by' => $this->user->id,
            'published_at' => now(),
        ]);

        $workflow->update(['published_version_id' => $version->id]);

        return $workflow;
    }
}
