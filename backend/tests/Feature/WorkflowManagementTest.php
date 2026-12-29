<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Models\Workflow;
use App\Models\WorkflowVersion;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class WorkflowManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Organization $organization;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);

        $this->user = User::factory()->create();

        $this->organization = $this->createOrganization('Main');

        OrganizationMember::create([
            'organization_id' => $this->organization->id,
            'user_id' => $this->user->id,
            'role_id' => $this->roleId('admin'),
            'status' => 'active',
            'joined_at' => now(),
        ]);

        $this->token = $this->tokenFor($this->user);
    }

    private function createOrganization(string $name): Organization
    {
        return Organization::create([
            'name' => $name,
            'slug' => strtolower($name),
            'owner_id' => $this->user->id,
            'status' => 'active',
        ]);
    }

    private function roleId(string $slug): int
    {
        return Role::where('slug', $slug)->value('id');
    }

    private function actAs(string $role): void
    {
        $this->user->memberships()->update([
            'role_id' => $this->roleId($role),
        ]);
    }

    private function api()
    {
        return $this->withHeaders([
            'Authorization' => 'Bearer '.$this->token,
            'X-Organization-Id' => $this->organization->id,
            'Accept' => 'application/json',
        ]);
    }

    public function test_admin_can_create_workflow(): void
    {
        $response = $this->api()->postJson(
            '/api/v1/workflows',
            [
                'name' => 'Customer Support AI',
                'description' => 'Support automation',
            ]
        );

        $response->assertCreated()
            ->assertJsonPath('data.name', 'Customer Support AI')
            ->assertJsonPath('data.status', 'draft')
            ->assertJsonPath('data.revision', 0);

        $this->assertDatabaseHas('workflows', [
            'organization_id' => $this->organization->id,
            'name' => 'Customer Support AI',
        ]);
    }

    public function test_workflow_draft_can_be_saved(): void
    {
        $workflow = $this->createWorkflow();

        $definition = $this->validDefinition();

        $response = $this->api()->putJson(
            "/api/v1/workflows/{$workflow->id}/draft",
            ['revision' => 0, 'definition' => $definition]
        );

        $response->assertOk();

        $this->assertDatabaseHas('workflows', [
            'id' => $workflow->id,
        ]);

        $this->assertEquals(
            $definition,
            $workflow->fresh()->draft_definition
        );
    }

    public function test_admin_can_publish_workflow(): void
    {
        $workflow = $this->createWorkflow();

        $workflow->update([
            'draft_definition' => $this->validDefinition(),
        ]);

        $response = $this->publish($workflow);

        $response->assertCreated()
            ->assertJsonPath('data.version', 1);

        $this->assertDatabaseHas('workflow_versions', [
            'workflow_id' => $workflow->id,
            'version' => 1,
        ]);

        $this->assertEquals(
            'published',
            $workflow->fresh()->status
        );
    }

    public function test_publishing_twice_creates_new_version(): void
    {
        $workflow = $this->createWorkflow();

        $workflow->update([
            'draft_definition' => $this->validDefinition(),
        ]);

        $this->publish($workflow)->assertCreated();

        $this->publish($workflow)->assertCreated();

        $this->assertDatabaseCount(
            'workflow_versions',
            2
        );
    }

    public function test_invalid_graph_cannot_be_published(): void
    {
        $workflow = $this->createWorkflow();

        $workflow->update([
            'draft_definition' => [
                'nodes' => [],
                'edges' => [],
                'settings' => [],
            ],
        ]);

        $this->publish($workflow)->assertUnprocessable();

        $this->assertDatabaseCount(
            'workflow_versions',
            0
        );
    }

    public function test_versions_are_immutable(): void
    {
        $workflow = $this->createWorkflow();

        $workflow->update([
            'draft_definition' => $this->validDefinition(),
        ]);

        $this->publish($workflow)->assertCreated();

        $version = WorkflowVersion::firstOrFail();

        $this->expectException(\LogicException::class);

        $version->update(['version' => 99]);
    }

    public function test_viewer_cannot_create_workflow(): void
    {
        $this->actAs('viewer');

        $this->api()->postJson('/api/v1/workflows', [
            'name' => 'Unauthorized Workflow',
        ])->assertForbidden();
    }

    public function test_user_cannot_access_another_organizations_workflow(): void
    {
        $otherOrganization = $this->createOrganization('Other');

        $workflow = Workflow::create([
            'organization_id' => $otherOrganization->id,
            'created_by' => $this->user->id,
            'name' => 'Private Workflow',
            'status' => 'draft',
            'draft_definition' => [
                'nodes' => [],
                'edges' => [],
                'settings' => [],
            ],
        ]);

        $this->api()->getJson(
            "/api/v1/workflows/{$workflow->id}"
        )->assertForbidden();
    }

    public function test_workflow_needs_a_name(): void
    {
        $this->api()->postJson('/api/v1/workflows', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('name');
    }

    public function test_workflow_name_must_be_unique_in_the_organization(): void
    {
        $this->createWorkflow('Taken');
        $other = $this->createWorkflow('Other');

        $this->api()->postJson('/api/v1/workflows', ['name' => 'Taken'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('name');

        $this->api()->putJson(
            "/api/v1/workflows/{$other->id}",
            ['name' => 'Taken']
        )->assertUnprocessable();

        // Saving a workflow under its own name is fine.
        $this->api()->putJson(
            "/api/v1/workflows/{$other->id}",
            ['name' => 'Other']
        )->assertOk();
    }

    public function test_workflow_can_be_renamed(): void
    {
        $workflow = $this->createWorkflow();

        $this->api()->putJson(
            "/api/v1/workflows/{$workflow->id}",
            ['name' => 'Renamed', 'description' => 'New text']
        )
            ->assertOk()
            ->assertJsonPath('data.name', 'Renamed')
            ->assertJsonPath('data.description', 'New text');
    }

    public function test_blank_draft_can_be_saved(): void
    {
        $workflow = $this->createWorkflow();

        $this->api()->putJson(
            "/api/v1/workflows/{$workflow->id}/draft",
            [
                'revision' => 0,
                'definition' => [
                    'nodes' => [],
                    'edges' => [],
                    'settings' => [],
                ],
            ]
        )->assertOk();
    }

    public function test_draft_with_unknown_node_in_edge_is_rejected(): void
    {
        $workflow = $this->createWorkflow();

        $definition = $this->validDefinition();
        $definition['edges'][0]['target'] = 'missing';

        $this->api()->putJson(
            "/api/v1/workflows/{$workflow->id}/draft",
            ['revision' => 0, 'definition' => $definition]
        )->assertUnprocessable();
    }

    public function test_list_only_shows_workflows_in_the_active_organization(): void
    {
        $workflow = $this->createWorkflow();

        Workflow::create([
            'organization_id' => $this->createOrganization('Other')->id,
            'created_by' => $this->user->id,
            'name' => 'Private Workflow',
        ]);

        $this->api()->getJson('/api/v1/workflows')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $workflow->id);
    }

    public function test_identical_workflows_can_both_be_published(): void
    {
        foreach (['First', 'Second'] as $name) {
            $workflow = $this->createWorkflow($name);

            $workflow->update([
                'draft_definition' => $this->validDefinition(),
            ]);

            $this->publish($workflow)->assertCreated();
        }
    }

    public function test_versions_can_be_listed(): void
    {
        $workflow = $this->publishedWorkflow();

        $this->api()->getJson(
            "/api/v1/workflows/{$workflow->id}/versions"
        )
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.version', 1);
    }

    public function test_published_workflow_is_archived_not_deleted(): void
    {
        $workflow = $this->publishedWorkflow();

        $this->api()->deleteJson("/api/v1/workflows/{$workflow->id}")
            ->assertOk();

        $this->assertSoftDeleted($workflow);
        $this->assertDatabaseCount('workflow_versions', 1);

        $this->api()->getJson("/api/v1/workflows/{$workflow->id}")
            ->assertNotFound();

        $this->api()->patchJson(
            "/api/v1/workflows/{$workflow->id}",
            ['name' => 'Changed']
        )->assertNotFound();

        $this->api()->getJson('/api/v1/workflows')
            ->assertJsonCount(0, 'data');

        // The name can be used again.
        $this->api()->postJson(
            '/api/v1/workflows',
            ['name' => $workflow->name]
        )->assertCreated();
    }

    public function test_member_can_edit_but_not_publish_or_archive(): void
    {
        $workflow = $this->createWorkflow();

        $workflow->update([
            'draft_definition' => $this->validDefinition(),
        ]);

        $this->actAs('member');

        $url = "/api/v1/workflows/{$workflow->id}";

        $this->api()->putJson($url, ['name' => 'Edited'])->assertOk();
        $this->publish($workflow)->assertForbidden();
        $this->api()->deleteJson($url)->assertForbidden();
    }

    public function test_viewer_can_only_read(): void
    {
        $workflow = $this->createWorkflow();

        $this->actAs('viewer');

        $url = "/api/v1/workflows/{$workflow->id}";

        $this->api()->getJson('/api/v1/workflows')->assertOk();
        $this->api()->getJson($url)->assertOk();
        $this->api()->putJson($url, ['name' => 'Edited'])->assertForbidden();
        $this->api()->putJson("{$url}/draft", [
            'revision' => 0,
            'definition' => $this->validDefinition(),
        ])->assertForbidden();
    }

    public function test_database_blocks_changes_to_versions(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('The trigger only exists on Postgres.');
        }

        $this->publishedWorkflow();

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('immutable');

        DB::table('workflow_versions')->update(['version' => 99]);
    }

    public function test_saving_and_publishing_increase_the_revision(): void
    {
        $workflow = $this->createWorkflow();

        $this->saveDraft($workflow, $this->validDefinition())
            ->assertOk()
            ->assertJsonPath('data.revision', 1);

        $this->publish($workflow)
            ->assertCreated()
            ->assertJsonPath('workflow.revision', 2)
            ->assertJsonPath('workflow.status', 'published');
    }

    public function test_outdated_revision_is_rejected(): void
    {
        $workflow = $this->createWorkflow();
        $newest = $this->validDefinition();

        $this->saveDraft($workflow, $newest)->assertOk();

        $blank = ['nodes' => [], 'edges' => [], 'settings' => []];

        $this->saveDraft($workflow, $blank, 0)->assertConflict();
        $this->publish($workflow, 0)->assertConflict();

        $this->assertEquals($newest, $workflow->fresh()->draft_definition);
        $this->assertDatabaseCount('workflow_versions', 0);
    }

    public function test_revision_is_required(): void
    {
        $workflow = $this->createWorkflow();
        $url = "/api/v1/workflows/{$workflow->id}";

        $this->api()->putJson("{$url}/draft", [
            'definition' => $this->validDefinition(),
        ])->assertJsonValidationErrors('revision');

        $this->api()->postJson("{$url}/publish")
            ->assertJsonValidationErrors('revision');
    }

    public function test_publishing_needs_the_publish_permission(): void
    {
        $workflow = $this->createWorkflow();
        $this->saveDraft($workflow, $this->validDefinition())->assertOk();

        $role = Role::where('slug', 'admin')->firstOrFail();
        $publish = Permission::where('slug', 'workflows.publish')->value('id');
        $delete = Permission::where('slug', 'workflows.delete')->value('id');

        $role->permissions()->detach($publish);
        $this->publish($workflow)->assertForbidden();

        // Being able to delete is neither enough nor required.
        $role->permissions()->attach($publish);
        $role->permissions()->detach($delete);
        $this->publish($workflow)->assertCreated();
    }

    public function test_allowed_actions_match_the_role(): void
    {
        $workflow = $this->createWorkflow();

        $expected = [
            'admin' => [true, true, true, true],
            'member' => [true, false, false, true],
            'viewer' => [false, false, false, false],
        ];

        foreach ($expected as $role => [$update, $publish, $delete, $execute]) {
            $this->actAs($role);

            $this->api()->getJson("/api/v1/workflows/{$workflow->id}")
                ->assertJsonPath('data.can.update', $update)
                ->assertJsonPath('data.can.publish', $publish)
                ->assertJsonPath('data.can.delete', $delete)
                ->assertJsonPath('data.can.execute', $execute);
        }
    }

    public function test_list_query_count_does_not_grow(): void
    {
        $count = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->api()->getJson('/api/v1/workflows')->assertOk();
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };

        $this->createWorkflow('First');
        $one = $count();

        for ($i = 0; $i < 9; $i++) {
            $this->createWorkflow("Extra {$i}");
        }

        // The first request may also load the signed-in user.
        $this->assertLessThanOrEqual($one, $count());
    }

    #[DataProvider('invalidDrafts')]
    public function test_invalid_connections_cannot_be_saved(
        array $nodes,
        array $edges,
        string $message
    ): void {
        $workflow = $this->createWorkflow();

        $this->saveDraft($workflow, $this->graph($nodes, $edges))
            ->assertUnprocessable()
            ->assertJsonPath('message', $message);
    }

    public static function invalidDrafts(): array
    {
        $flow = ['t' => 'trigger', 'a' => 'transform', 'b' => 'transform', 'o' => 'output'];
        $condition = ['c' => 'condition', 'o' => 'output'];
        $switch = ['s' => 'switch', 'o' => 'output'];

        return [
            'loop' => [$flow, [['a', 'b'], ['b', 'a']], 'Circular connections are not allowed.'],
            'self' => [$flow, [['a', 'a']], 'A node cannot connect to itself.'],
            'duplicate' => [$flow, [['t', 'a'], ['t', 'a']], 'Duplicate connections are not allowed.'],
            'into trigger' => [$flow, [['a', 't']], 'Invalid trigger or output connection.'],
            'out of output' => [$flow, [['o', 'a']], 'Invalid trigger or output connection.'],
            'condition without branch' => [$condition, [['c', 'o']], '"Condition": Invalid source handle.'],
            'branch on other node' => [$flow, [['a', 'b', 'true']], '"Transform": Invalid source handle.'],
            'switch without case' => [$switch, [['s', 'o']], '"Switch": Invalid source handle.'],
            'switch with bad case' => [$switch, [['s', 'o', 'case-a b']], '"Switch": Invalid source handle.'],
        ];
    }

    public function test_switch_branches_can_be_saved(): void
    {
        $this->saveDraft($this->createWorkflow(), $this->graph(
            ['t' => 'trigger', 's' => 'switch', 'o' => 'output', 'p' => 'output'],
            [['t', 's'], ['s', 'o', 'case-paid'], ['s', 'p', 'default']]
        ))->assertOk();
    }

    public function test_oversized_draft_is_rejected(): void
    {
        $definition = $this->validDefinition();
        $definition['nodes'][0]['data']['label'] = str_repeat('x', 524288);

        $this->saveDraft($this->createWorkflow(), $definition)
            ->assertJsonValidationErrors('definition');
    }

    #[DataProvider('unpublishable')]
    public function test_incomplete_workflow_cannot_be_published(
        array $nodes,
        array $edges,
        string $message,
        array $data = []
    ): void {
        $workflow = $this->createWorkflow();

        // Unfinished work can be saved, just not published.
        $this->saveDraft($workflow, $this->graph($nodes, $edges, $data))
            ->assertOk();

        $this->publish($workflow)
            ->assertUnprocessable()
            ->assertJsonPath('message', $message);

        $this->assertDatabaseCount('workflow_versions', 0);
    }

    public static function unpublishable(): array
    {
        $with = fn (string $type) => ['t' => 'trigger', 'n' => $type, 'o' => 'output'];
        $line = [['t', 'n'], ['n', 'o']];
        $ai = ['provider' => 'openai', 'model' => 'm', 'prompt' => 'p'];
        $if = ['field' => 'x', 'operator' => 'exists'];

        return [
            'no trigger' => [['o' => 'output'], [], 'Exactly one trigger is required.'],
            'two triggers' => [['t' => 'trigger', 'u' => 'trigger', 'o' => 'output'], [['t', 'o'], ['u', 'o']], 'Exactly one trigger is required.'],
            'no output' => [['t' => 'trigger'], [], 'At least one output is required.'],
            'unreachable' => [['t' => 'trigger', 'o' => 'output', 'p' => 'output'], [['t', 'o']], '"Output": This node must be reachable from the trigger.'],
            'dead end' => [$with('transform'), [['t', 'n'], ['t', 'o']], '"Transform": This node needs an outgoing connection.', ['expression' => 'x']],
            'one branch' => [$with('condition'), [['t', 'n'], ['n', 'o', 'true']], '"Condition": Both condition branches must be connected.', $if],
            'ai provider' => [$with('ai'), $line, '"Reply": The selected provider is invalid.', ['label' => 'Reply', 'provider' => 'other'] + $ai],
            'ai prompt' => [$with('ai'), $line, '"Ai": The prompt field is required.', ['label' => ' ', 'prompt' => ''] + $ai],
            'http not https' => [$with('http'), $line, '"Http": The url field must be a valid URL.', ['method' => 'GET', 'url' => 'http://example.com']],
            'transform' => [$with('transform'), $line, '"Transform": The expression field is required.'],
            'transform path' => [$with('transform'), $line, '"Transform": Enter a field path such as customer.name, or $ for the whole input.', ['expression' => 'upper(name)']],
            'ai credential' => [$with('ai'), $line, '"Ai": Choose an AI credential.', $ai],
            'switch branch' => [$with('switch'), [['t', 'n'], ['n', 'o', 'default']], '"Switch": All switch branches must be connected.', ['cases_json' => '[{"id":"a","value":1}]']],
            'condition path' => [$with('condition'), [['t', 'n'], ['n', 'o', 'true'], ['n', 'o', 'false']], '"Condition": Enter a field path such as customer.name, or $ for the whole input.', ['field' => 'a b'] + $if],
            'condition number' => [$with('condition'), [['t', 'n'], ['n', 'o', 'true'], ['n', 'o', 'false']], '"Condition": Enter a number to compare with.', ['field' => 'x', 'operator' => 'gt', 'value' => 'many']],
            'http host not allowed' => [$with('http'), $line, '"Http": HTTP destination is not permitted.', ['method' => 'GET', 'url' => 'https://example.com']],
        ];
    }

    #[DataProvider('publishableConditions')]
    public function test_condition_with_both_branches_can_be_published(
        array $condition
    ): void {
        $workflow = $this->createWorkflow();

        $this->saveDraft($workflow, $this->graph(
            ['t' => 'trigger', 'n' => 'condition', 'o' => 'output', 'p' => 'output'],
            [['t', 'n'], ['n', 'o', 'true'], ['n', 'p', 'false']],
            $condition
        ))->assertOk();

        $this->publish($workflow)->assertCreated();
    }

    public static function publishableConditions(): array
    {
        return [
            'exists' => [['field' => 'x', 'operator' => 'exists']],
            'not exists' => [['field' => 'x', 'operator' => 'not_exists']],
            'number' => [['field' => 'x', 'operator' => 'gte', 'value' => '5']],
            'rules only' => [['rules_json' => '[{"field":"x","operator":"lt","value":5}]']],
        ];
    }

    public function test_ai_nodes_can_have_mappings(): void
    {
        $this->saveDraft($this->createWorkflow(), $this->graph(
            ['t' => 'trigger', 'n' => 'ai', 'o' => 'output'],
            [['t', 'n'], ['n', 'o']],
            ['input_mapping' => '{"a":"b"}', 'output_mapping' => '{"c":"d"}']
        ))->assertOk();
    }

    public function test_schedule_trigger_needs_a_cron(): void
    {
        $workflow = $this->createWorkflow();
        $definition = $this->validDefinition();
        $definition['nodes'][0]['data']['mode'] = 'schedule';

        $this->saveDraft($workflow, $definition)->assertOk();
        $this->publish($workflow)->assertJsonValidationErrors('cron');

        $definition['nodes'][0]['data']['cron'] = '0 9 * * *';

        $this->saveDraft($workflow, $definition)->assertOk();
        $this->publish($workflow)->assertCreated();
    }

    #[DataProvider('invalidCrons')]
    public function test_invalid_cron_cannot_be_published(string $cron): void
    {
        $workflow = $this->createWorkflow();
        $definition = $this->validDefinition();
        $definition['nodes'][0]['data'] = [
            'label' => 'Nightly',
            'mode' => 'schedule',
            'cron' => $cron,
        ];

        $this->saveDraft($workflow, $definition)->assertOk();
        $this->publish($workflow)->assertJsonValidationErrors([
            'cron' => '"Nightly": A valid five-field UTC cron expression is required.',
        ]);
    }

    public static function invalidCrons(): array
    {
        return [
            'words' => ['every day'],
            'four fields' => ['0 9 * *'],
            'six fields' => ['0 0 9 * * *'],
            'out of range' => ['99 9 * * *'],
            'shortcut' => ['@daily'],
            'never happens' => ['0 0 31 2 *'],
        ];
    }

    #[DataProvider('unusedCrons')]
    public function test_cron_is_ignored_without_a_schedule(string $cron): void
    {
        $workflow = $this->createWorkflow();
        $definition = $this->validDefinition();
        $definition['nodes'][0]['data']['mode'] = 'manual';
        $definition['nodes'][0]['data']['cron'] = $cron;

        $this->saveDraft($workflow, $definition)->assertOk();
        $this->publish($workflow)->assertCreated();
    }

    public static function unusedCrons(): array
    {
        return [
            'empty' => [''],
            'half typed' => ['0 9'],
        ];
    }

    #[DataProvider('triggerTypes')]
    public function test_only_known_trigger_types_can_be_published(
        string $type,
        int $status
    ): void {
        $workflow = $this->createWorkflow();
        $definition = $this->validDefinition();
        $definition['nodes'][0]['data']['mode'] = $type;
        $definition['nodes'][0]['data']['cron'] = '0 9 * * *';

        $this->saveDraft($workflow, $definition)->assertOk();
        $this->publish($workflow)->assertStatus($status);
    }

    public static function triggerTypes(): array
    {
        return [
            'manual' => ['manual', 201],
            'webhook' => ['webhook', 201],
            'schedule' => ['schedule', 201],
            'unknown' => ['email', 422],
        ];
    }

    /**
     * Build a definition from [id => type] and [source, target, handle].
     * $data is given to the node with ID "n".
     */
    private function graph(array $nodes, array $edges, array $data = []): array
    {
        return [
            'nodes' => collect($nodes)->map(fn ($type, $id) => [
                'id' => $id,
                'type' => $type,
                'position' => ['x' => 0, 'y' => 0],
                'data' => $id === 'n' ? $data : [],
            ])->values()->all(),
            'edges' => collect($edges)->map(fn ($edge, $index) => [
                'id' => "edge-{$index}",
                'source' => $edge[0],
                'target' => $edge[1],
                'sourceHandle' => $edge[2] ?? null,
            ])->all(),
            'settings' => [],
        ];
    }

    private function saveDraft(
        Workflow $workflow,
        array $definition,
        ?int $revision = null
    ): TestResponse {
        return $this->api()->putJson(
            "/api/v1/workflows/{$workflow->id}/draft",
            [
                'revision' => $revision ?? $workflow->fresh()->revision,
                'definition' => $definition,
            ]
        );
    }

    private function publish(
        Workflow $workflow,
        ?int $revision = null
    ): TestResponse {
        return $this->api()->postJson(
            "/api/v1/workflows/{$workflow->id}/publish",
            ['revision' => $revision ?? $workflow->fresh()->revision]
        );
    }

    private function publishedWorkflow(): Workflow
    {
        $workflow = $this->createWorkflow();

        $workflow->update([
            'draft_definition' => $this->validDefinition(),
        ]);

        $this->publish($workflow)->assertCreated();

        return $workflow;
    }

    private function createWorkflow(
        string $name = 'Test Workflow'
    ): Workflow {
        return Workflow::create([
            'organization_id' => $this->organization->id,
            'created_by' => $this->user->id,
            'name' => $name,
            'status' => 'draft',
            'draft_definition' => [
                'nodes' => [],
                'edges' => [],
                'settings' => [],
            ],
        ]);
    }

    private function validDefinition(): array
    {
        return [
            'nodes' => [
                [
                    'id' => 'trigger-1',
                    'type' => 'trigger',
                    'position' => ['x' => 100, 'y' => 100],
                    'data' => ['label' => 'Trigger'],
                ],
                [
                    'id' => 'transform-1',
                    'type' => 'transform',
                    'position' => ['x' => 300, 'y' => 100],
                    'data' => [
                        'label' => 'Transform',
                        'expression' => 'message',
                    ],
                ],
                [
                    'id' => 'output-1',
                    'type' => 'output',
                    'position' => ['x' => 500, 'y' => 100],
                    'data' => ['label' => 'Output'],
                ],
            ],
            'edges' => [
                [
                    'id' => 'edge-1',
                    'source' => 'trigger-1',
                    'target' => 'transform-1',
                ],
                [
                    'id' => 'edge-2',
                    'source' => 'transform-1',
                    'target' => 'output-1',
                ],
            ],
            'settings' => [],
        ];
    }
}
