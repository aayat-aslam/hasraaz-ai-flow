<?php

namespace Tests\Feature;

use App\Http\Resources\WorkflowVersionResource;
use App\Models\User;
use App\Models\Workflow;
use App\Models\WorkflowVersion;
use App\Services\Execution\ExecutionEngine;
use App\Services\Execution\SubworkflowCompiler;
use App\Services\OrganizationService;
use App\Services\Workflow\WorkflowGraphValidator;
use App\Services\Workflow\WorkflowService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class SubworkflowTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private string $organizationId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
        $this->user = User::factory()->create();
        $this->organizationId = (string) app(OrganizationService::class)
            ->createForUser($this->user, 'Main')->id;
    }

    /**
     * @param  array<string, array>  $nodes  type and data for each ID
     * @param  list<array{string, string}>  $edges
     */
    private function graph(array $nodes, array $edges): array
    {
        return [
            'nodes' => array_map(fn (string $id) => [
                'id' => $id,
                'type' => $nodes[$id][0],
                'position' => ['x' => 0, 'y' => 0],
                'data' => $nodes[$id][1] ?? [],
            ], array_keys($nodes)),
            'edges' => array_map(fn (array $edge) => [
                'id' => implode('-', $edge),
                'source' => $edge[0],
                'target' => $edge[1],
            ], $edges),
            'settings' => [],
        ];
    }

    /** A trigger, what is given, and an output, in a row. */
    private function row(array ...$middle): array
    {
        $nodes = ['t' => ['trigger']];

        foreach ($middle as $index => $node) {
            $nodes["n{$index}"] = $node;
        }

        $nodes['o'] = ['output'];
        $ids = array_keys($nodes);

        return $this->graph($nodes, array_map(
            null,
            array_slice($ids, 0, -1),
            array_slice($ids, 1)
        ));
    }

    private function using(string $versionId, array $data = []): array
    {
        return ['subworkflow', ['workflow_version_id' => $versionId, ...$data]];
    }

    private function draft(array $graph, ?Workflow $workflow = null): Workflow
    {
        $service = app(WorkflowService::class);
        $workflow ??= $service->create(
            $this->organizationId,
            $this->user->id,
            ['name' => Str::random(12)]
        )->fresh();

        return $service->updateDraft($workflow, $graph, $workflow->revision);
    }

    private function publish(array $graph, ?Workflow $workflow = null): WorkflowVersion
    {
        $workflow = $this->draft($graph, $workflow);

        return app(WorkflowService::class)
            ->publish($workflow, $this->user->id, $workflow->revision)['version'];
    }

    private function refused(string $message, callable $action): void
    {
        try {
            $action();
        } catch (ValidationException $exception) {
            $this->assertSame($message, $exception->validator->errors()->first());

            return;
        }

        $this->fail("Accepted, but expected: {$message}");
    }

    private function outcome(WorkflowVersion $version, array $input): mixed
    {
        $run = app(ExecutionEngine::class)
            ->start($version->workflow, $this->user, $input, (string) Str::uuid());
        $execution = ($run['execution'] ?? $run[0])->fresh();
        $this->assertSame('succeeded', $execution->status, (string) $execution->error_message);

        return $execution->nodes()->where('node_key', 'o')->sole()->output_data['value'];
    }

    /** Joins two values and returns one of them, by the name of its node. */
    private function child(string $field = 'first'): array
    {
        return $this->graph([
            't' => ['trigger'],
            'first' => ['transform', ['expression' => 'a']],
            'second' => ['transform', ['expression' => 'b']],
            'join' => ['merge'],
            'o' => ['output', ['field' => $field]],
        ], [
            ['t', 'first'], ['t', 'second'],
            ['first', 'join'], ['second', 'join'], ['join', 'o'],
        ]);
    }

    public function test_a_sub_workflow_runs_as_part_of_the_workflow(): void
    {
        $child = $this->publish($this->child());
        $parent = $this->publish($this->row($this->using($child->id)));

        // Its output returns only the chosen field.
        $this->assertSame(1, $this->outcome($parent, ['a' => 1, 'b' => 2]));

        // Used twice in a row, and one level deeper, with mappings.
        $swap = ['input_mapping' => '{"a":"x.b","b":"x.a"}', 'output_mapping' => '{"got":"$"}'];
        $nested = $this->publish($this->row(
            $this->using($parent->id, $swap),
            ['transform', ['expression' => 'got']],
        ));
        $this->assertSame(2, $this->outcome($nested, ['x' => ['a' => 1, 'b' => 2]]));

        $twice = $this->publish($this->graph([
            't' => ['trigger'],
            'one' => $this->using($child->id),
            'two' => $this->using($child->id, ['input_mapping' => $swap['input_mapping']]),
            'join' => ['merge'],
            'o' => ['output'],
        ], [['t', 'one'], ['t', 'two'], ['one', 'join'], ['two', 'join'], ['join', 'o']]));
        $this->assertEquals(
            ['one' => 1, 'two' => 2],
            $this->outcome($twice, ['a' => 1, 'b' => 9, 'x' => ['a' => 1, 'b' => 2]])
        );
    }

    public function test_the_editor_gets_the_source_and_a_run_the_compiled_graph(): void
    {
        $child = $this->publish($this->child());
        $source = $this->row($this->using($child->id));
        $version = $this->publish($source)->fresh();
        $types = fn (array $graph) => array_column($graph['nodes'], 'type');

        $this->assertNotContains('subworkflow', $types($version->definition));
        $this->assertContains('subflow_boundary', $types($version->definition));
        // PostgreSQL sorts the keys, so not the hash of what is read back.
        $this->assertNotSame(hash('sha256', json_encode($source)), $version->checksum);

        $dependency = [
            'workflow_id' => $child->workflow_id,
            'version_id' => $child->id,
            'version' => 1,
        ];
        $data = $this->withToken($this->tokenFor($this->user))
            ->getJson("/api/v1/workflows/{$version->workflow_id}/versions", [
                'X-Organization-Id' => $this->organizationId,
            ])->assertOk()->json('data.0');
        $this->assertSame(['trigger', 'subworkflow', 'output'], $types($data['definition']));
        $this->assertEquals([$dependency], $data['subflow_dependencies']);

        // A version from before sub-workflows has only its definition.
        $old = WorkflowVersion::create([
            'workflow_id' => $child->workflow_id, 'version' => 9,
            'definition' => $this->row(), 'checksum' => str_repeat('a', 64),
            'created_by' => $this->user->id, 'published_at' => now(),
        ]);
        $this->assertSame(['trigger', 'output'], $types(
            (new WorkflowVersionResource($old))->resolve()['definition']
        ));
    }

    public function test_a_published_workflow_keeps_the_version_it_was_made_with(): void
    {
        $child = $this->publish($this->child());
        $parent = $this->publish($this->row($this->using($child->id)));

        $this->publish($this->child('second'), $child->workflow->fresh());
        $this->assertSame(1, $this->outcome($parent, ['a' => 1, 'b' => 2]));

        app(WorkflowService::class)->delete($child->workflow);
        $this->assertSame(1, $this->outcome($parent, ['a' => 1, 'b' => 2]));

        // But nothing new can be made with it.
        $this->refused(
            'Referenced sub-workflow is unavailable.',
            fn () => $this->publish($this->row($this->using($child->id)))
        );
    }

    public function test_a_version_is_needed_to_publish_but_not_to_save(): void
    {
        foreach ([[], ['workflow_version_id' => 'latest']] as $data) {
            $workflow = $this->draft($this->row(
                ['subworkflow', ['label' => 'Clean up', ...$data]]
            ));

            $this->refused(
                '"Clean up": Choose a published workflow.',
                fn () => app(WorkflowService::class)
                    ->publish($workflow, $this->user->id, $workflow->revision)
            );
        }

        $this->assertDatabaseCount('workflow_versions', 0);
    }

    public function test_only_suitable_workflows_can_be_used(): void
    {
        $child = $this->publish($this->child());
        $parent = $this->publish($this->row($this->using($child->id)));

        $this->refused(
            'A workflow cannot reference itself.',
            fn () => $this->publish($this->row($this->using($child->id)), $child->workflow->fresh())
        );
        $this->refused(
            'Recursive sub-workflow dependency detected.',
            fn () => $this->publish($this->row($this->using($parent->id)), $child->workflow->fresh())
        );

        $scheduled = $this->row();
        $scheduled['nodes'][0]['data'] = ['mode' => 'schedule', 'cron' => '0 9 * * *'];
        $scheduled = $this->publish($scheduled);
        $this->refused(
            'Only manually triggered workflows can be reused.',
            fn () => $this->publish($this->row($this->using($scheduled->id)))
        );

        // One of another organization looks like one that doesn't exist.
        $this->organizationId = (string) app(OrganizationService::class)
            ->createForUser($this->user, 'Other')->id;
        $this->refused(
            'Referenced sub-workflow is unavailable.',
            fn () => $this->publish($this->row($this->using($child->id)))
        );
    }

    public function test_a_draft_cannot_contain_compiled_parts(): void
    {
        $this->refused(
            'Internal sub-workflow nodes cannot be authored directly.',
            fn () => $this->draft($this->row(['subflow_boundary']))
        );
        $this->refused(
            'Reserved sub-workflow metadata.',
            fn () => $this->draft($this->row(['transform', ['_subflow_origin' => ['x']]]))
        );

        $graph = $this->row();
        $graph['edges'][0]['_subflow_source'] = 'x';
        $this->refused(
            'Reserved sub-workflow edge metadata.',
            fn () => $this->draft($graph)
        );
    }

    public function test_imported_nodes_have_to_be_configured(): void
    {
        $this->refused(
            '"Prices": This node has to be configured. Open it, fill in its settings and choose "Mark as configured".',
            fn () => $this->publish($this->row(
                ['http', ['label' => 'Prices', 'needs_configuration' => true]]
            ))
        );

        // An AI node may only have known settings. This is one of them.
        $this->draft($this->row(['ai', ['needs_configuration' => true]]));
    }

    public function test_an_ai_node_can_be_part_of_a_sub_workflow(): void
    {
        $child = $this->publish($this->row());
        $version = WorkflowVersion::create([
            'workflow_id' => $child->workflow_id, 'version' => 2,
            'definition' => $this->row(['ai', ['prompt' => 'Hi']]),
            'checksum' => str_repeat('a', 64),
            'created_by' => $this->user->id, 'published_at' => now(),
        ]);
        $graph = $this->row($this->using($version->id));

        $compiled = app(SubworkflowCompiler::class)
            ->compile($this->draft($graph), $graph)['definition'];

        app(WorkflowGraphValidator::class)->validateStructure($compiled);
        $this->assertContains('ai', array_column($compiled['nodes'], 'type'));
    }

    public function test_a_large_workflow_without_sub_workflows_can_still_be_published(): void
    {
        $version = $this->publish($this->row(
            ...array_fill(0, 120, ['transform', ['expression' => '$']])
        ));

        $this->assertCount(122, $version->definition['nodes']);
        $this->assertSame([], $version->subflow_dependencies);
    }
}
