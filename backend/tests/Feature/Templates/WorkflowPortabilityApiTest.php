<?php

namespace Tests\Feature\Templates;

use App\Models\User;
use App\Models\Workflow;
use App\Services\OrganizationService;
use App\Services\Workflow\WorkflowService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

final class WorkflowPortabilityApiTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private string $organizationId;

    private Workflow $workflow;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
        $this->user = User::factory()->create();
        $this->organizationId = (string) app(OrganizationService::class)
            ->createForUser($this->user, 'Main')->id;

        $service = app(WorkflowService::class);
        $workflow = $service->create(
            $this->organizationId,
            $this->user->id,
            ['name' => 'Original']
        )->fresh();

        $this->workflow = $service->updateDraft($workflow, [
            'nodes' => [
                ['id' => 't', 'type' => 'trigger', 'position' => ['x' => 0, 'y' => 0], 'data' => []],
                ['id' => 'o', 'type' => 'output', 'position' => ['x' => 200, 'y' => 0], 'data' => []],
            ],
            'edges' => [['id' => 'e', 'source' => 't', 'target' => 'o']],
            'settings' => ['demo' => true],
        ], $workflow->revision);
    }

    private function send(
        string $method,
        string $path,
        array $data = [],
        ?string $key = null
    ): TestResponse {
        return $this->actingAs($this->user, 'api')->json($method, "/api/v1{$path}", $data, [
            'X-Organization-Id' => $this->organizationId,
            'Idempotency-Key' => $key ?? (string) Str::uuid(),
        ]);
    }

    private function package(): array
    {
        return $this->send('GET', "/workflows/{$this->workflow->id}/export")
            ->assertOk()->json('data');
    }

    public function test_an_exported_workflow_can_be_imported(): void
    {
        $id = $this->send('POST', '/workflows/import', [
            'name' => 'Copy', 'package' => $this->package(),
        ])->assertCreated()->json('data.workflow_id');

        $draft = Workflow::findOrFail($id)->draft_definition;
        $this->assertSame(['t', 'o'], array_column($draft['nodes'], 'id'));
        // Settings of the original, like the demo mark, are not copied.
        $this->assertSame([], $draft['settings']);
    }

    public function test_a_used_name_is_refused_but_a_retry_is_not(): void
    {
        $package = $this->package();

        $this->send('POST', '/workflows/import', ['name' => 'Original', 'package' => $package])
            ->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->assertDatabaseCount('workflow_imports', 0);

        $key = (string) Str::uuid();
        $body = ['name' => 'Copy', 'package' => $package];
        $first = $this->send('POST', '/workflows/import', $body, $key)->assertCreated();
        $this->send('POST', '/workflows/import', $body, $key)->assertOk()
            ->assertJsonPath('data.workflow_id', $first->json('data.workflow_id'));
        $this->assertDatabaseCount('workflows', 2);
    }

    public function test_the_name_of_an_archived_workflow_can_be_used(): void
    {
        $package = $this->package();
        app(WorkflowService::class)->delete($this->workflow);

        $this->send('POST', '/workflows/import', ['name' => 'Original', 'package' => $package])
            ->assertCreated();
    }

    public function test_sharing_with_a_wrong_organization_id_is_explained(): void
    {
        $version = $this->send('POST', '/templates', [
            'workflow_id' => $this->workflow->id, 'name' => 'Template',
            'category' => 'other', 'confirmed' => true,
        ])->assertCreated()->json('data');
        $share = fn (string $id) => $this->send('POST', "/templates/{$version['template_id']}/shares", [
            'version_id' => $version['version_id'], 'recipient_organization_id' => $id, 'confirmed' => true,
        ]);

        $share((string) Str::uuid())->assertUnprocessable()
            ->assertJsonPath('message', 'No organization has this ID. Check it and try again.');
        $share('abc')->assertUnprocessable()
            ->assertJsonPath('message', 'This is not an organization ID. Check it and try again.');
        $this->assertDatabaseCount('workflow_template_shares', 0);

        $other = app(OrganizationService::class)->createForUser(User::factory()->create(), 'Other');
        $share((string) $other->id)->assertNoContent();
        $this->assertDatabaseCount('workflow_template_shares', 1);
    }

    public function test_installing_a_template_checks_the_name_too(): void
    {
        $version = $this->send('POST', '/templates', [
            'workflow_id' => $this->workflow->id,
            'name' => 'Template',
            'category' => 'other',
            'confirmed' => true,
        ])->assertCreated()->json('data');
        $path = "/templates/{$version['template_id']}/versions/{$version['version_id']}/install";

        $this->send('POST', $path, ['name' => 'Original'])
            ->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->send('POST', $path, ['name' => 'Installed'])->assertCreated();
    }
}
