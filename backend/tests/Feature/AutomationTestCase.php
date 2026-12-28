<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Workflow;
use App\Models\WorkflowVersion;
use App\Services\OrganizationService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

abstract class AutomationTestCase extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
    }

    protected function publishedWorkflow(
        string $triggerType = 'manual',
        array $middleNodes = []
    ): array {
        $user = User::factory()->create();

        $organization = app(
            OrganizationService::class
        )->createForUser(
            $user,
            'Automation Test'
        );

        $nodes = [
            [
                'id' => 'trigger',
                'type' => 'trigger',
                'position' => [
                    'x' => 0,
                    'y' => 0,
                ],
                'data' => [
                    'label' => 'Trigger',
                    'mode' => $triggerType,
                    'cron' => $triggerType === 'schedule'
                        ? '* * * * *'
                        : '',
                ],
            ],
            ...$middleNodes,
            [
                'id' => 'output',
                'type' => 'output',
                'position' => [
                    'x' => 400,
                    'y' => 0,
                ],
                'data' => [
                    'label' => 'Output',
                ],
            ],
        ];

        $edges = [];

        for ($i = 0; $i < count($nodes) - 1; $i++) {

            $edges[] = [

                'id' => 'edge-' . $i,

                'source' => $nodes[$i]['id'],

                'target' => $nodes[$i + 1]['id'],

                'sourceHandle' => 'out',

                'targetHandle' => 'in',
            ];
        }

        $definition = [
            'nodes' => $nodes,
            'edges' => $edges,
            'settings' => [],
        ];

        $workflow = new Workflow();

        $workflow->forceFill([

            'id' => (string) Str::uuid(),

            'organization_id' => $organization->id,

            'created_by' => $user->id,

            'name' => 'Automation workflow',

            'description' => 'Test workflow',

            'status' => 'draft',

            'draft_definition' => $definition,

            'revision' => 1,
        ]);

        $workflow->save();

        $version = new WorkflowVersion();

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
        ]);

        $version->save();

        $workflow->forceFill([

            'status' => 'published',

            'published_version_id' => $version->id,

            'published_at' => now(),
        ])->save();

        return [
            $user,
            $organization,
            $workflow->fresh(),
        ];
    }
}
