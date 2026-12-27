<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Workflow;
use App\Models\WorkflowVersion;
use App\Services\OrganizationService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WorkflowEditorTest extends TestCase
{
    use RefreshDatabase;

    private Workflow $workflow;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);

        $user = User::factory()->create();

        $organization = app(OrganizationService::class)
            ->createForUser($user, 'Test Company');

        $this->workflow = Workflow::create([
            'organization_id' => $organization->id,
            'created_by' => $user->id,
            'name' => 'Test Workflow',
            'status' => 'draft',
            'revision' => 0,
            'draft_definition' => [
                'nodes' => [],
                'edges' => [],
                'settings' => [],
            ],
        ]);

        $this->actingAs($user, 'api');

        $this->withHeader(
            'X-Organization-Id',
            $organization->id
        );
    }

    private function endpoint(): string
    {
        return "/api/v1/workflows/{$this->workflow->id}";
    }

    private function definition(): array
    {
        return [
            'nodes' => [
                [
                    'id' => 'trigger-1',
                    'type' => 'trigger',
                    'position' => [
                        'x' => 100,
                        'y' => 100,
                    ],
                    'data' => [
                        'label' => 'Trigger',
                        'mode' => 'manual',
                    ],
                ],
                [
                    'id' => 'output-1',
                    'type' => 'output',
                    'position' => [
                        'x' => 400,
                        'y' => 100,
                    ],
                    'data' => [
                        'label' => 'Output',
                    ],
                ],
            ],

            'edges' => [
                [
                    'id' => 'edge-1',
                    'source' => 'trigger-1',
                    'target' => 'output-1',
                    'sourceHandle' => 'out',
                    'targetHandle' => 'in',
                ],
            ],

            'settings' => [],
        ];
    }

    public function test_draft_save_increments_revision(): void
    {
        $this->putJson(
            $this->endpoint() . '/draft',
            [
                'revision' => 0,
                'definition' => $this->definition(),
            ]
        )
            ->assertOk()
            ->assertJsonPath('data.revision', 1);
    }

    public function test_stale_revision_is_rejected(): void
    {
        $this->putJson(
            $this->endpoint() . '/draft',
            [
                'revision' => 0,
                'definition' => $this->definition(),
            ]
        )->assertOk();

        $this->putJson(
            $this->endpoint() . '/draft',
            [
                'revision' => 0,
                'definition' => [
                    'nodes' => [],
                    'edges' => [],
                    'settings' => [],
                ],
            ]
        )->assertStatus(409);

        $this->assertCount(
            2,
            $this->workflow->fresh()->draft_definition['nodes']
        );
    }

    public function test_empty_draft_can_be_saved(): void
    {
        $this->putJson(
            $this->endpoint() . '/draft',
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

    public function test_empty_workflow_cannot_be_published(): void
    {
        $this->postJson(
            $this->endpoint() . '/publish',
            ['revision' => 0]
        )->assertUnprocessable();
    }

    public function test_valid_workflow_can_be_published(): void
    {
        $this->putJson(
            $this->endpoint() . '/draft',
            [
                'revision' => 0,
                'definition' => $this->definition(),
            ]
        )->assertOk();

        $this->postJson(
            $this->endpoint() . '/publish',
            ['revision' => 1]
        )
            ->assertCreated()
            ->assertJsonPath('data.version', 1)
            ->assertJsonPath('workflow.revision', 2);

        $this->assertDatabaseHas(
            'workflow_versions',
            [
                'workflow_id' => $this->workflow->id,
                'version' => 1,
            ]
        );
    }

    public function test_published_snapshot_is_unchanged_after_draft_edit(): void
    {
        $this->putJson(
            $this->endpoint() . '/draft',
            [
                'revision' => 0,
                'definition' => $this->definition(),
            ]
        )->assertOk();

        $this->postJson(
            $this->endpoint() . '/publish',
            ['revision' => 1]
        )->assertCreated();

        $updatedDefinition = $this->definition();

        $updatedDefinition['nodes'][0]['data']['label']
            = 'Updated Trigger';

        $this->putJson(
            $this->endpoint() . '/draft',
            [
                'revision' => 2,
                'definition' => $updatedDefinition,
            ]
        )->assertOk();

        $version = WorkflowVersion::query()
            ->where('workflow_id', $this->workflow->id)
            ->firstOrFail();

        $this->assertEquals(
            'Trigger',
            $version->definition['nodes'][0]['data']['label']
        );
    }
}
