<?php

namespace Tests\Feature\Templates;

use App\Models\User;
use App\Models\Workflow;
use App\Services\OrganizationService;
use App\Services\Templates\TemplateAccess;
use App\Services\Templates\TemplateService;
use App\Services\Templates\WorkflowImportService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\TestCase;

final class TemplateManagementTest extends TestCase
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

            'Template Test '.Str::random(8)
        );

        $organizationId = DB::table(
            'organization_members'
        )
            ->where('user_id', $user->id)
            ->value('organization_id');

        return [$user, $organizationId];
    }

    private function graph(): array
    {
        return [
            'nodes' => [
                [
                    'id' => 'trigger',

                    'type' => 'trigger',

                    'position' => [
                        'x' => 0,
                        'y' => 0,
                    ],

                    'data' => [
                        'label' => 'Trigger',
                    ],
                ],

                [
                    'id' => 'output',

                    'type' => 'output',

                    'position' => [
                        'x' => 200,
                        'y' => 0,
                    ],

                    'data' => [
                        'label' => 'Output',
                    ],
                ],
            ],

            'edges' => [
                [
                    'id' => 'edge-1',

                    'source' => 'trigger',

                    'target' => 'output',
                ],
            ],
        ];
    }

    private function workflow(
        User $user,
        string $organizationId
    ): Workflow {
        $id = (string) Str::uuid();

        DB::table('workflows')->insert([
            'id' => $id,

            'organization_id' => $organizationId,

            'created_by' => $user->id,

            'name' => 'Test Workflow',

            'status' => 'draft',

            'draft_definition' => json_encode($this->graph()),

            'revision' => 1,

            'created_at' => now(),

            'updated_at' => now(),
        ]);

        return Workflow::findOrFail($id);
    }

    private function metadata(): array
    {
        return [
            'name' => 'Example Template',

            'description' => 'Reusable workflow',

            'category' => 'productivity',
        ];
    }

    public function test_template_starts_private(): void
    {
        [$user, $organizationId] = $this->tenant();

        $workflow = $this->workflow(
            $user,
            $organizationId
        );

        $version = app(TemplateService::class)
            ->create(
                $workflow,

                $user,

                $this->metadata()
            );

        $this->assertSame(
            1,
            $version->version
        );

        $this->assertNull(
            $version->template->marketplace_version_id
        );
    }

    public function test_template_version_is_immutable(): void
    {
        [$user, $org] = $this->tenant();

        $version = app(TemplateService::class)
            ->create(
                $this->workflow($user, $org),

                $user,

                $this->metadata()
            );

        $this->expectException(
            \LogicException::class
        );

        $version->update([
            'name' => 'Unauthorized update',
        ]);
    }

    public function test_new_template_version_preserves_old_version(): void
    {
        [$user, $org] = $this->tenant();

        $workflow = $this->workflow(
            $user,
            $org
        );

        $service = app(TemplateService::class);

        $first = $service->create(
            $workflow,
            $user,
            $this->metadata()
        );

        $second = $service->version(
            $first->template,

            $workflow,

            $user,

            [
                ...$this->metadata(),

                'name' => 'Updated template',
            ],

            1
        );

        $this->assertSame(
            2,
            $second->version
        );

        $this->assertSame(
            'Example Template',

            $first->fresh()->name
        );
    }

    public function test_cross_tenant_private_access_is_denied(): void
    {
        [$owner, $orgA] = $this->tenant();

        [, $orgB] = $this->tenant();

        $version = app(TemplateService::class)
            ->create(
                $this->workflow($owner, $orgA),

                $owner,

                $this->metadata()
            );

        try {
            app(TemplateAccess::class)->version(
                $orgB,

                $version->template_id,

                $version->id
            );

            $this->fail('Expected access denial.');
        } catch (HttpExceptionInterface $exception) {
            $this->assertSame(
                404,

                $exception->getStatusCode()
            );
        }
    }

    public function test_shared_template_version_can_be_accessed(): void
    {
        [$owner, $orgA] = $this->tenant();

        [, $orgB] = $this->tenant();

        $service = app(TemplateService::class);

        $version = $service->create(
            $this->workflow($owner, $orgA),

            $owner,

            $this->metadata()
        );

        $service->share(
            $version->template,

            $version->id,

            $orgB,

            $owner
        );

        $result = app(TemplateAccess::class)
            ->version(
                $orgB,

                $version->template_id,

                $version->id
            );

        $this->assertSame(
            $version->id,

            $result->id
        );
    }

    public function test_share_revocation_blocks_future_access(): void
    {
        [$owner, $orgA] = $this->tenant();

        [, $orgB] = $this->tenant();

        $service = app(TemplateService::class);

        $version = $service->create(
            $this->workflow($owner, $orgA),

            $owner,

            $this->metadata()
        );

        $service->share(
            $version->template,

            $version->id,

            $orgB,

            $owner
        );

        $service->revoke(
            $version->template,

            $orgB
        );

        try {
            app(TemplateAccess::class)->version(
                $orgB,

                $version->template_id,

                $version->id
            );

            $this->fail('Expected access denial.');
        } catch (HttpExceptionInterface $exception) {
            $this->assertSame(
                404,

                $exception->getStatusCode()
            );
        }
    }

    public function test_marketplace_lists_only_approved_version(): void
    {
        [$owner, $orgA] = $this->tenant();

        [, $orgB] = $this->tenant();

        $workflow = $this->workflow(
            $owner,
            $orgA
        );

        $service = app(TemplateService::class);

        $first = $service->create(
            $workflow,

            $owner,

            $this->metadata()
        );

        $first->template->update([
            'marketplace_version_id' => $first->id,
        ]);

        $service->version(
            $first->template,

            $workflow,

            $owner,

            $this->metadata(),

            1
        );

        $results = app(TemplateAccess::class)
            ->listing(
                $orgB,

                'marketplace'
            );

        $this->assertSame(
            1,

            $results->total()
        );

        $this->assertSame(
            $first->id,

            $results->items()[0]->version_id
        );
    }

    public function test_workflow_import_is_idempotent(): void
    {
        [$user, $org] = $this->tenant();

        $service = app(
            WorkflowImportService::class
        );

        $key = (string) Str::uuid();

        $first = $service->createDraft(
            $org,

            $user,

            'Imported Workflow',

            $this->graph(),

            $key
        );

        $second = $service->createDraft(
            $org,

            $user,

            'Imported Workflow',

            $this->graph(),

            $key
        );

        $this->assertSame(
            $first['workflow_id'],

            $second['workflow_id']
        );

        $this->assertTrue(
            $second['replayed']
        );

        $this->assertDatabaseCount(
            'workflow_imports',

            1
        );

        $this->assertDatabaseHas(
            'workflows',
            [
                'id' => $first['workflow_id'],

                'organization_id' => $org,

                'status' => 'draft',
            ]
        );
    }

    public function test_archive_preserves_versions(): void
    {
        [$user, $org] = $this->tenant();

        $service = app(TemplateService::class);

        $version = $service->create(
            $this->workflow($user, $org),

            $user,

            $this->metadata()
        );

        $service->archive(
            $version->template
        );

        $this->assertNotNull(
            $version->template->fresh()->archived_at
        );

        $this->assertDatabaseHas(
            'workflow_template_versions',
            ['id' => $version->id]
        );
    }
}
