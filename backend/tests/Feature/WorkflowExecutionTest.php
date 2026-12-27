<?php

namespace Tests\Feature;

use App\Contracts\Execution\NodeRunnerInterface;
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
use App\Services\Execution\ExecutionEngine;
use App\Services\Execution\NodeRegistry;
use App\Services\Execution\NodeResult;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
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

    private function node(string $executionId, string $key): NodeExecution
    {
        return NodeExecution::query()
            ->where('execution_id', $executionId)
            ->where('node_key', $key)
            ->firstOrFail();
    }

    private function transformThrows(\Throwable $exception): void
    {
        app(NodeRegistry::class)->register(
            'transform',
            new class($exception) implements NodeRunnerInterface
            {
                public function __construct(private \Throwable $exception) {}

                public function execute(array $node, mixed $input): NodeResult
                {
                    throw $this->exception;
                }
            }
        );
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
