<?php

namespace Tests\Feature\Templates;

use App\Models\Organization;
use App\Models\Role;
use App\Models\User;
use App\Models\Workflow;
use App\Models\WorkflowVersion;
use App\Services\Execution\ExecutionEngine;
use App\Services\OrganizationService;
use App\Services\Workflow\WorkflowService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

abstract class TemplateApiTestCase extends TestCase
{
    use RefreshDatabase;

    protected User $owner;

    protected Organization $company;

    protected User $stranger;

    protected Organization $other;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        [$this->owner, $this->company] = $this->tenant('Company');
        [$this->stranger, $this->other] = $this->tenant('Other');
    }

    protected function tenant(string $name): array
    {
        $user = User::factory()->create();

        return [$user, app(OrganizationService::class)->createForUser($user, $name)];
    }

    protected function member(string $role): User
    {
        $user = User::factory()->create();
        $this->company->memberships()->create([
            'user_id' => $user->id, 'status' => 'active', 'joined_at' => now(),
            'role_id' => Role::where('slug', $role)->sole()->id,
        ]);

        return $user;
    }

    protected function send(User $user, Organization $org, string $method, string $path, array $data = [], ?string $key = null): TestResponse
    {
        $this->forgetAuth();

        return $this->withToken($this->tokenFor($user))->json($method, "/api/v1{$path}", $data, [
            'X-Organization-Id' => $org->id,
            'Idempotency-Key' => $key ?? (string) Str::uuid(),
        ]);
    }

    protected function mine(string $method, string $path, array $data = [], ?string $key = null): TestResponse
    {
        return $this->send($this->owner, $this->company, $method, $path, $data, $key);
    }

    protected function theirs(string $method, string $path, array $data = []): TestResponse
    {
        return $this->send($this->stranger, $this->other, $method, $path, $data);
    }

    protected function graph(array $nodes, array $edges): array
    {
        return [
            'nodes' => array_map(fn ($id) => [
                'id' => $id, 'type' => $nodes[$id][0], 'position' => ['x' => 0, 'y' => 0],
                'data' => $nodes[$id][1] ?? [],
            ], array_keys($nodes)),
            'edges' => array_map(fn ($e) => [
                'id' => implode('-', $e), 'source' => $e[0], 'target' => $e[1],
            ] + (isset($e[2]) ? ['sourceHandle' => $e[2]] : []), $edges),
            'settings' => [],
        ];
    }

    protected function row(array ...$middle): array
    {
        $nodes = ['t' => ['trigger']];
        foreach ($middle as $i => $node) {
            $nodes["n{$i}"] = $node;
        }
        $nodes['o'] = ['output'];
        $ids = array_keys($nodes);

        return $this->graph($nodes, array_map(null, array_slice($ids, 0, -1), array_slice($ids, 1)));
    }

    protected function draft(array $graph, ?Workflow $workflow = null): Workflow
    {
        $service = app(WorkflowService::class);
        $workflow ??= $service->create($this->company->id, $this->owner->id, ['name' => 'W '.Str::random(8)])->fresh();

        return $service->updateDraft($workflow, $graph, $workflow->revision);
    }

    protected function publish(array $graph, ?Workflow $workflow = null): WorkflowVersion
    {
        $workflow = $this->draft($graph, $workflow);

        return app(WorkflowService::class)->publish($workflow, $this->owner->id, $workflow->revision)['version'];
    }

    protected function refusal(array $graph): string
    {
        $w = $this->draft($graph);

        return (string) $this->mine('POST', "/workflows/{$w->id}/publish", ['revision' => $w->revision])
            ->assertUnprocessable()->json('message');
    }

    protected function using(WorkflowVersion $version, array $data = []): array
    {
        return ['subworkflow', ['workflow_version_id' => $version->id, ...$data]];
    }

    protected function template(string $name = 'Mail helper', string $category = 'support', ?Workflow $w = null): array
    {
        $w ??= $this->draft($this->row());

        return $this->mine('POST', '/templates', [
            'workflow_id' => $w->id, 'name' => $name, 'description' => 'Sorts letters',
            'category' => $category, 'confirmed' => true,
        ])->assertCreated()->json('data');
    }

    protected function approve(array $version): void
    {
        $this->artisan('templates:review', ['versionId' => $version['version_id'], '--publish' => $version['checksum']])
            ->expectsConfirmation('Approve this reviewed version for marketplace publication?', 'yes')
            ->assertSuccessful();
    }

    protected function ids(TestResponse $response): array
    {
        return array_column($response->assertOk()->json('data'), 'version_id');
    }

    protected function newVersion(array $of, int $expected = 1, ?array $graph = null): TestResponse
    {
        return $this->mine('POST', "/templates/{$of['template_id']}/versions", [
            'workflow_id' => $this->draft($graph ?? $this->row(['transform', ['expression' => 'a']]))->id,
            'name' => 'Second', 'category' => 'support', 'confirmed' => true, 'expected_version' => $expected,
        ]);
    }

    protected function execute(WorkflowVersion $version, array $input)
    {
        return app(ExecutionEngine::class)
            ->start($version->workflow, $this->owner, $input, (string) Str::uuid())['execution']->fresh();
    }

    protected function onlyOnPostgres(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Needs PostgreSQL.');
        }
    }
}
