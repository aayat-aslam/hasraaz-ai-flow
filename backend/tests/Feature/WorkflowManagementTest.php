<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\Role;
use App\Models\User;
use App\Models\Workflow;
use App\Models\WorkflowVersion;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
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
            'Authorization' => 'Bearer ' . $this->token,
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
            ->assertJsonPath('data.status', 'draft');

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
            ['definition' => $definition]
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

        $response = $this->api()->postJson(
            "/api/v1/workflows/{$workflow->id}/publish"
        );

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

        $this->api()->postJson(
            "/api/v1/workflows/{$workflow->id}/publish"
        )->assertCreated();

        $this->api()->postJson(
            "/api/v1/workflows/{$workflow->id}/publish"
        )->assertCreated();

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

        $this->api()->postJson(
            "/api/v1/workflows/{$workflow->id}/publish"
        )->assertUnprocessable();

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

        $this->api()->postJson(
            "/api/v1/workflows/{$workflow->id}/publish"
        )->assertCreated();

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
            ['definition' => ['nodes' => [], 'edges' => []]]
        )->assertOk();
    }

    public function test_draft_with_unknown_node_in_edge_is_rejected(): void
    {
        $workflow = $this->createWorkflow();

        $definition = $this->validDefinition();
        $definition['edges'][0]['target'] = 'missing';

        $this->api()->putJson(
            "/api/v1/workflows/{$workflow->id}/draft",
            ['definition' => $definition]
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

            $this->api()->postJson(
                "/api/v1/workflows/{$workflow->id}/publish"
            )->assertCreated();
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
        $this->api()->postJson("{$url}/publish")->assertForbidden();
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

    private function publishedWorkflow(): Workflow
    {
        $workflow = $this->createWorkflow();

        $workflow->update([
            'draft_definition' => $this->validDefinition(),
        ]);

        $this->api()->postJson(
            "/api/v1/workflows/{$workflow->id}/publish"
        )->assertCreated();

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
                    'id' => 'ai-1',
                    'type' => 'ai',
                    'position' => ['x' => 300, 'y' => 100],
                    'data' => [
                        'label' => 'AI',
                        'provider' => 'openai',
                        'model' => 'gpt-4.1-mini',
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
                    'target' => 'ai-1',
                ],
                [
                    'id' => 'edge-2',
                    'source' => 'ai-1',
                    'target' => 'output-1',
                ],
            ],
            'settings' => [],
        ];
    }
}
