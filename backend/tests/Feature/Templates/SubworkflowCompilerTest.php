<?php

namespace Tests\Feature\Templates;

use App\Models\User;
use App\Models\Workflow;
use App\Services\Execution\DependencyInputKey;
use App\Services\Execution\SubworkflowCompiler;
use App\Services\OrganizationService;
use App\Services\Templates\CanonicalJson;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class SubworkflowCompilerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
    }

    private function tenant(): array
    {
        $user = User::factory()->create();

        app(OrganizationService::class)->createForUser(
            $user,

            'Subflow Test '.Str::random(8)
        );

        $id = DB::table('organization_members')
            ->where('user_id', $user->id)
            ->value('organization_id');

        return [$user, $id];
    }

    private function node(
        string $id,
        string $type,
        array $data = []
    ): array {
        return [
            'id' => $id,

            'type' => $type,

            'position' => [
                'x' => 0,
                'y' => 0,
            ],

            'data' => [
                'label' => $id,

                ...$data,
            ],
        ];
    }

    private function graph(
        ?string $versionId = null
    ): array {
        $nodes = [
            $this->node('start', 'trigger'),
        ];

        $edges = [];

        if ($versionId) {
            $nodes[] = $this->node(
                'call',
                'subworkflow',
                [
                    'workflow_version_id' => $versionId,
                ]
            );

            $edges[] = [
                'id' => 'e1',

                'source' => 'start',

                'target' => 'call',
            ];

            $edges[] = [
                'id' => 'e2',

                'source' => 'call',

                'target' => 'end',
            ];
        } else {
            $edges[] = [
                'id' => 'e1',

                'source' => 'start',

                'target' => 'end',
            ];
        }

        $nodes[] = $this->node(
            'end',
            'output'
        );

        return [
            'nodes' => $nodes,

            'edges' => $edges,
        ];
    }

    private function makeWorkflow(
        User $user,
        string $org,
        ?string $versionId = null
    ): Workflow {
        $id = (string) Str::uuid();

        DB::table('workflows')->insert([
            'id' => $id,

            'organization_id' => $org,

            'created_by' => $user->id,

            'name' => 'Workflow '.Str::random(5),

            'status' => 'draft',

            'draft_definition' => json_encode($this->graph($versionId)),

            'revision' => 1,

            'created_at' => now(),

            'updated_at' => now(),
        ]);

        return Workflow::findOrFail($id);
    }

    private function publishFixture(
        Workflow $workflow,
        User $user
    ): string {
        $id = (string) Str::uuid();

        $definition = $workflow->draft_definition;

        DB::table('workflow_versions')->insert([
            'id' => $id,

            'workflow_id' => $workflow->id,

            'version' => 1,

            'definition' => json_encode(
                $definition
            ),

            'checksum' => CanonicalJson::hash($definition),

            'created_by' => $user->id,

            'published_at' => now(),
        ]);

        DB::table('workflows')
            ->where('id', $workflow->id)
            ->update([
                'status' => 'published',

                'published_version_id' => $id,
            ]);

        return $id;
    }

    public function test_subworkflow_is_compiled_into_dag(): void
    {
        [$user, $org] = $this->tenant();

        $child = $this->makeWorkflow(
            $user,
            $org
        );

        $versionId = $this->publishFixture(
            $child,
            $user
        );

        $parent = $this->makeWorkflow(
            $user,
            $org,
            $versionId
        );

        $result = app(
            SubworkflowCompiler::class
        )->compile(
            $parent,

            $parent->draft_definition
        );

        $types = array_column(
            $result['definition']['nodes'],

            'type'
        );

        $this->assertNotContains(
            'subworkflow',
            $types
        );

        $this->assertContains(
            'subflow_boundary',
            $types
        );

        $this->assertSame(
            1,

            count(
                array_filter(
                    $types,

                    fn ($type) => $type === 'trigger'
                )
            )
        );

        $this->assertSame(
            $versionId,

            $result['dependencies'][0]['version_id']
        );

        $ids = array_column(
            $result['definition']['nodes'],
            'id'
        );

        $this->assertSame(
            count($ids),

            count(array_unique($ids))
        );
    }

    public function test_cross_tenant_subworkflow_is_rejected(): void
    {
        [$userA, $orgA] = $this->tenant();

        [$userB, $orgB] = $this->tenant();

        $child = $this->makeWorkflow(
            $userA,
            $orgA
        );

        $versionId = $this->publishFixture(
            $child,
            $userA
        );

        $parent = $this->makeWorkflow(
            $userB,
            $orgB,
            $versionId
        );

        $this->expectException(
            ValidationException::class
        );

        app(SubworkflowCompiler::class)->compile(
            $parent,

            $parent->draft_definition
        );
    }

    public function test_direct_recursive_dependency_is_rejected(): void
    {
        [$user, $org] = $this->tenant();

        $workflow = $this->makeWorkflow(
            $user,
            $org
        );

        $versionId = $this->publishFixture(
            $workflow,
            $user
        );

        $this->expectException(
            ValidationException::class
        );

        app(SubworkflowCompiler::class)->compile(
            $workflow,

            $this->graph($versionId)
        );
    }

    public function test_internal_boundary_cannot_be_authored(): void
    {
        $graph = $this->graph();

        $graph['nodes'][] = $this->node(
            'injected',
            'subflow_boundary'
        );

        $this->expectException(
            ValidationException::class
        );

        app(SubworkflowCompiler::class)
            ->assertAuthoredGraph($graph);
    }

    public function test_logical_dependency_key_is_preserved(): void
    {
        $this->assertSame(
            'customer',

            DependencyInputKey::resolve([
                'source' => 'sf_generated_id',

                '_subflow_source' => 'customer',
            ])
        );

        $this->assertSame(
            'original',

            DependencyInputKey::resolve([
                'source' => 'original',
            ])
        );
    }
}
