<?php

namespace Tests\Feature\Assistant;

use App\Jobs\Assistant\ProcessAssistantGeneration;
use App\Models\AiCredential;
use App\Models\AiModel;
use App\Models\Organization;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Models\Workflow;
use App\Services\OrganizationService;
use App\Services\Templates\PortableWorkflow;
use App\Services\Workflow\WorkflowService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

final class AssistantApiTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Organization $company;

    private AiModel $model;

    private AiCredential $credential;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $this->owner = User::factory()->create();
        $this->company = app(OrganizationService::class)->createForUser($this->owner, 'Company');
        $this->model = AiModel::create([
            'provider' => 'openai', 'model' => 'm', 'name' => 'M', 'enabled' => true,
            'supports_structured_output' => true, 'max_output_tokens' => 4096,
            'input_price_micros_per_million' => 1000000, 'output_price_micros_per_million' => 2000000,
        ]);
        $this->credential = AiCredential::create([
            'organization_id' => $this->company->id, 'created_by' => $this->owner->id,
            'provider' => 'openai', 'name' => 'Key', 'api_key' => 'SECRET-KEY', 'enabled' => true,
        ]);
    }

    private function member(string $role): User
    {
        $user = User::factory()->create();
        $this->company->memberships()->create([
            'user_id' => $user->id, 'status' => 'active', 'joined_at' => now(),
            'role_id' => Role::where('slug', $role)->sole()->id,
        ]);

        return $user;
    }

    private function api(string $method, string $path, array $data = [], ?User $user = null, ?Organization $organization = null, ?string $key = null): TestResponse
    {
        $this->forgetAuth();

        return $this->withToken($this->tokenFor($user ?? $this->owner))->json($method, "/api/v1/assistant{$path}", $data, [
            'X-Organization-Id' => ($organization ?? $this->company)->id,
            'Idempotency-Key' => $key ?? (string) Str::uuid(),
        ]);
    }

    private function request(array $more = []): array
    {
        return [
            'mode' => 'generate', 'prompt' => 'Sort my letters', 'confirmed' => true,
            'model_id' => $this->model->id, 'credential_id' => $this->credential->id, ...$more,
        ];
    }

    private function answer(array $more = []): array
    {
        $node = fn (string $key, string $type) => ['key' => $key, 'type' => $type, 'label' => ucfirst($key), 'configuration_hint' => 'Hint'];
        $edge = fn (string $from, string $to, string $branch = 'default') => ['source' => $from, 'target' => $to, 'branch' => $branch];

        return [
            'title' => 'Letter sorter', 'summary' => 'Sorts letters.',
            'nodes' => [$node('start', 'trigger'), $node('urgent', 'condition'), $node('sum', 'ai'), $node('yes', 'output'), $node('no', 'output')],
            'edges' => [$edge('start', 'urgent'), $edge('urgent', 'sum', 'true'), $edge('urgent', 'no', 'false'), $edge('sum', 'yes')],
            'recommendations' => [['category' => 'cost', 'node_key' => 'sum', 'message' => 'Use a small model.']],
            ...$more,
        ];
    }

    private function process(string $id, array $answer): void
    {
        Http::preventStrayRequests();
        Http::fake(['https://api.openai.com/*' => Http::response([
            'id' => 'r1', 'status' => 'completed',
            'output' => [['type' => 'message', 'content' => [['type' => 'output_text', 'text' => json_encode($answer)]]]],
            'usage' => ['input_tokens' => 1000, 'output_tokens' => 500],
        ])]);

        app()->call([new ProcessAssistantGeneration($id), 'handle']);
    }

    private function workflow(): Workflow
    {
        $service = app(WorkflowService::class);
        $workflow = $service->create($this->company->id, $this->owner->id, ['name' => 'Mine'])->fresh();
        $node = fn (string $id, string $type) => ['id' => $id, 'type' => $type, 'position' => ['x' => 0, 'y' => 0], 'data' => ['label' => 'PRIVATE']];

        return $service->updateDraft($workflow, [
            'nodes' => [$node('t', 'trigger'), $node('o', 'output')],
            'edges' => [['id' => 'e', 'source' => 't', 'target' => 'o']],
            'settings' => [],
        ], $workflow->revision);
    }

    public function test_a_request_becomes_a_draft_workflow(): void
    {
        $key = (string) Str::uuid();
        $id = $this->api('POST', '/generations', $this->request(), key: $key)->assertAccepted()
            ->assertJsonPath('data.status', 'queued')->json('data.id');
        $this->api('POST', '/generations', $this->request(), key: $key)->assertAccepted()
            ->assertJsonPath('data.id', $id)->assertJsonPath('data.replayed', true);
        $this->api('POST', '/generations', $this->request(['prompt' => 'Else']), key: $key)->assertConflict();
        $this->api('POST', "/generations/{$id}/apply")->assertConflict();

        $this->process($id, $this->answer());

        $this->api('GET', "/generations/{$id}")->assertOk()
            ->assertJsonPath('data.status', 'completed')
            ->assertJsonPath('data.prompt', 'Sort my letters')
            ->assertJsonPath('data.result.title', 'Letter sorter')
            ->assertJsonPath('data.estimated_cost_micros', 2000);
        $this->api('GET', '/generations')->assertOk()->assertJsonPath('data.0.id', $id);
        $this->api('GET', '/usage')->assertOk()->assertJson(['data' => [
            'requests' => 1, 'completed' => 1, 'input_tokens' => 1000, 'output_tokens' => 500, 'estimated_cost_micros' => 2000,
        ]]);
        $this->assertDatabaseHas('billing_ai_reservations', [
            'node_execution_id' => $id, 'subject_type' => 'assistant_generation', 'status' => 'settled', 'actual_tokens' => 1500,
        ]);

        $workflow = Workflow::find($this->api('POST', "/generations/{$id}/apply")->assertCreated()->json('data.workflow_id'));
        $this->assertSame(['Letter sorter', 'draft', null], [$workflow->name, $workflow->status, $workflow->published_version_id]);
        $this->assertCount(5, $workflow->draft_definition['nodes']);
        $this->api('POST', "/generations/{$id}/apply")->assertOk()->assertJsonPath('data.workflow_id', $workflow->id);
    }

    public function test_a_draft_is_published_only_after_each_marked_node_is_configured(): void
    {
        $id = $this->api('POST', '/generations', $this->request())->json('data.id');
        $this->process($id, $this->answer());
        $workflow = Workflow::find($this->api('POST', "/generations/{$id}/apply")->json('data.workflow_id'));
        $settings = [
            'condition' => ['field' => '$', 'operator' => 'equals', 'value' => 'x'],
            'ai' => [
                'provider' => 'openai', 'model' => 'm', 'credential_id' => $this->credential->id,
                'prompt' => 'Sum up', 'response_format' => 'text',
            ],
        ];
        // Only marked nodes have a hint, and an export has none.
        foreach ([1, 2] as $index) {
            $data = $workflow->draft_definition['nodes'][$index]['data'];
            $this->assertSame([true, 'Hint'], [$data['needs_configuration'], $data['configuration_hint']]);
        }
        $this->assertSame(['label' => 'Start'], $workflow->draft_definition['nodes'][0]['data']);
        $this->assertStringNotContainsString(
            'configuration_hint',
            json_encode(app(PortableWorkflow::class)->definition($workflow->draft_definition))
        );

        $service = app(WorkflowService::class);
        $configure = function (bool $confirmed) use ($service, $settings, &$workflow): void {
            $graph = $workflow->draft_definition;
            foreach ($graph['nodes'] as &$node) {
                if (isset($settings[$node['type']])) {
                    $node['data'] = [
                        ...$node['data'], ...$settings[$node['type']],
                        'needs_configuration' => $node['type'] === 'ai' && ! $confirmed,
                    ];
                }
            }
            unset($node);
            $workflow = $service->updateDraft($workflow, $graph, $workflow->revision);
        };
        $publish = function () use ($service, &$workflow): void {
            $service->publish($workflow, $this->owner->id, $workflow->revision);
        };

        // Everything is filled in, but nobody has confirmed the AI node.
        $configure(false);
        try {
            $publish();
            $this->fail('An unconfirmed node was published.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('"Sum": This node has to be configured.', $exception->getMessage());
        }
        $this->assertNull($workflow->fresh()->published_version_id);

        $configure(true);
        $publish();
        $this->assertNotNull($workflow->fresh()->published_version_id);
    }

    public function test_a_name_that_is_taken_is_refused(): void
    {
        $this->workflow();
        $id = $this->api('POST', '/generations', $this->request())->json('data.id');
        $this->process($id, $this->answer(['title' => 'Mine']));

        $this->api('POST', "/generations/{$id}/apply")->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->api('POST', "/generations/{$id}/apply", ['name' => 'Other'])->assertCreated();
    }

    public function test_a_review_sends_only_the_shape_of_the_workflow(): void
    {
        $workflow = $this->workflow();
        $review = fn (int $revision) => $this->request(['mode' => 'review', 'workflow_id' => $workflow->id, 'expected_revision' => $revision]);
        $this->api('POST', '/generations', $this->request(['mode' => 'review']))->assertUnprocessable();
        $this->api('POST', '/generations', $review($workflow->revision + 1))->assertConflict();
        $id = $this->api('POST', '/generations', $review($workflow->revision))->assertAccepted()->json('data.id');

        $this->process($id, $this->answer([
            'nodes' => [], 'edges' => [], 'recommendations' => [['category' => 'cost', 'node_key' => 'n1', 'message' => 'Fine.']],
        ]));

        Http::assertSent(fn ($request) => ! str_contains($request->body(), 'PRIVATE'));
        $this->api('GET', "/generations/{$id}")->assertJsonPath('data.status', 'completed')->assertJsonPath('data.result.definition', null);
        $this->api('POST', "/generations/{$id}/apply")->assertConflict();
    }

    public function test_an_unusable_answer_is_refused_but_counted(): void
    {
        $id = $this->api('POST', '/generations', $this->request())->json('data.id');
        $this->process($id, $this->answer(['edges' => []]));

        $this->api('GET', "/generations/{$id}")->assertJsonPath('data.status', 'rejected')
            ->assertJsonPath('data.error_code', 'INVALID_GENERATED_GRAPH')->assertJsonPath('data.input_tokens', 1000);
        $this->assertSame(1500, (int) DB::table('billing_usage_months')->value('ai_tokens_used'));
    }

    public function test_only_a_refused_request_releases_its_reservation(): void
    {
        $statuses = [401, 429, 500];
        Http::preventStrayRequests();
        Http::fake(['https://api.openai.com/*' => Http::sequence(array_map(fn (int $status) => Http::response([], $status), $statuses))]);

        $results = array_map(function () {
            $id = $this->api('POST', '/generations', $this->request())->json('data.id');
            app()->call([new ProcessAssistantGeneration($id), 'handle']);

            $data = $this->api('GET', "/generations/{$id}")->json('data');

            return [
                $data['status'],
                $data['error_code'],
                DB::table('billing_ai_reservations')->where('node_execution_id', $id)->value('status'),
                (int) DB::table('billing_usage_months')->value('ai_tokens_reserved') > 0,
            ];
        }, $statuses);

        $this->assertSame([
            ['failed', 'PROVIDER_HTTP_401', 'settled', false],
            ['failed', 'PROVIDER_HTTP_429', 'settled', false],
            ['unknown', 'PROVIDER_OUTCOME_UNKNOWN', 'unknown', true],
        ], $results);
        $this->assertSame(0, (int) DB::table('billing_usage_months')->value('ai_tokens_used'));
    }

    public function test_key_names_need_the_permission_for_integrations(): void
    {
        $viewer = $this->member('viewer');
        $this->api('GET', '/options', user: $viewer)->assertJsonCount(1, 'data.credentials');

        Role::where('slug', 'viewer')->sole()->permissions()
            ->detach(Permission::where('slug', 'integrations.view')->sole());
        $this->api('GET', '/options', user: $viewer)->assertOk()
            ->assertJsonCount(0, 'data.credentials')->assertJsonCount(1, 'data.models');
    }

    public function test_prompts_have_versions(): void
    {
        $first = $this->api('POST', '/prompts', ['name' => 'Style', 'instructions' => 'Short names'])->assertCreated()->json('data');
        $path = "/prompts/{$first['id']}";
        $new = ['expected_version' => 1, 'instructions' => 'Long names'];
        $second = $this->api('POST', "$path/versions", $new)->assertCreated()->json('data');
        $this->api('POST', "$path/versions", $new)->assertConflict();

        $this->api('GET', '/prompts')->assertOk()->assertJsonPath('data.0.version_id', $second['version_id']);
        $this->assertSame([2, 1], array_column($this->api('GET', "$path/versions")->assertOk()->json('data'), 'version'));

        $id = $this->api('POST', '/generations', $this->request(['prompt_version_id' => $first['version_id']]))->assertAccepted()->json('data.id');
        $this->process($id, $this->answer());
        Http::assertSent(fn ($request) => str_contains($request->body(), 'Short names'));

        $this->api('DELETE', $path)->assertNoContent();
        $this->assertSame([], $this->api('GET', '/prompts')->json('data'));
        $this->api('POST', '/generations', $this->request(['prompt_version_id' => $first['version_id']]))->assertNotFound();
    }

    public function test_options_and_workflows_show_only_what_can_be_used(): void
    {
        AiModel::create(['provider' => 'openai', 'model' => 'x', 'name' => 'No price', 'enabled' => true, 'supports_structured_output' => true]);
        $response = $this->api('GET', '/options')->assertOk()->assertJsonCount(1, 'data.models')->assertJsonCount(1, 'data.credentials');
        $this->assertStringNotContainsString('SECRET-KEY', $response->getContent());

        $workflow = $this->workflow();
        $this->api('GET', '/workflows')->assertJsonPath('data.0.id', $workflow->id);
        app(WorkflowService::class)->delete($workflow);
        $this->api('GET', '/workflows')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_roles_and_other_organizations(): void
    {
        $id = $this->api('POST', '/generations', $this->request())->json('data.id');
        $prompt = $this->api('POST', '/prompts', ['name' => 'Style', 'instructions' => 'Short'])->json('data.id');

        // Everyone in the organization has their own history.
        $viewer = $this->member('viewer');
        $this->api('GET', '/options', user: $viewer)->assertOk();
        $this->api('POST', '/generations', $this->request(), $viewer)->assertForbidden();
        $this->api('POST', '/prompts', ['name' => 'A', 'instructions' => 'B'], $viewer)->assertForbidden();
        $this->api('DELETE', "/prompts/{$prompt}", user: $viewer)->assertForbidden();
        $this->api('GET', "/generations/{$id}", user: $this->member('admin'))->assertNotFound();

        $stranger = User::factory()->create();
        $other = app(OrganizationService::class)->createForUser($stranger, 'Other');
        $this->api('GET', "/generations/{$id}", user: $stranger, organization: $other)->assertNotFound();
        $this->api('POST', "/generations/{$id}/apply", user: $stranger, organization: $other)->assertNotFound();
        $this->api('GET', "/prompts/{$prompt}/versions", user: $stranger, organization: $other)->assertNotFound();
        $this->api('POST', '/generations', $this->request(), $stranger, $other)->assertNotFound();
        $this->api('GET', '/options', user: $stranger)->assertForbidden();

        $this->forgetAuth();
        $this->getJson('/api/v1/assistant/options')->assertUnauthorized();
        $this->api('GET', '/generations/not-an-id')->assertNotFound();
    }

    public function test_requests_have_a_limit_of_their_own(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->api('POST', '/generations')->assertUnprocessable();
        }

        $this->api('POST', '/generations')->assertTooManyRequests();
        $this->api('GET', '/generations')->assertOk();
    }

    private function submit(array $more = []): string
    {
        return $this->api('POST', '/generations', $this->request($more))->assertAccepted()->json('data.id');
    }

    private function assertGeneration(string $id, string $status, ?string $error = null): void
    {
        $this->assertDatabaseHas('assistant_generations', ['id' => $id, 'status' => $status, 'error_code' => $error]);
    }

    public function test_an_organization_can_have_only_so_many_waiting_requests(): void
    {
        config(['assistant.max_pending_per_organization' => 1]);
        $id = $this->submit();
        $this->api('POST', '/generations', $this->request())->assertTooManyRequests();

        $this->process($id, $this->answer());
        $this->submit();
    }

    public function test_the_provider_gets_only_so_many_requests_a_minute(): void
    {
        config(['assistant.requests_per_provider_per_minute' => 1]);
        $this->travelTo(now()->startOfMinute());
        [$first, $second, $third] = [$this->submit(), $this->submit(), $this->submit()];

        $this->process($first, $this->answer());
        app()->call([new ProcessAssistantGeneration($second), 'handle']);
        Http::assertSentCount(1);
        $this->assertGeneration($first, 'completed');
        $this->assertGeneration($second, 'failed', 'PRE_SUBMISSION_REJECTED');

        $this->travel(1)->minutes();
        app()->call([new ProcessAssistantGeneration($third), 'handle']);
        $this->assertGeneration($third, 'completed');
    }

    #[TestWith(['billing_plans', 'ai_token_limit'])]
    #[TestWith(['billing_plans', 'ai_cost_limit_micros'])]
    #[TestWith(['organization_billing', 'trial_ends_at'])]
    public function test_the_provider_is_not_called_without_a_plan_or_quota(string $table, string $column): void
    {
        $id = $this->submit();
        DB::table($table)->update([$column => $column === 'trial_ends_at' ? now()->subMinute() : 1]);

        $this->process($id, $this->answer());

        Http::assertNothingSent();
        $this->assertGeneration($id, 'failed', 'PRE_SUBMISSION_REJECTED');
        $this->assertDatabaseEmpty('billing_ai_reservations');

        if ($column === 'trial_ends_at') {
            $this->api('POST', '/generations', $this->request())->assertPaymentRequired();
        }
    }

    public function test_the_dispatcher_sends_waiting_requests_to_the_queue(): void
    {
        $id = $this->submit();
        Queue::fake();

        $this->artisan('assistant:dispatch')->assertSuccessful();

        Queue::assertCount(1);
        Queue::assertPushedOn('assistant', ProcessAssistantGeneration::class, fn ($job) => $job->generationId === $id);
    }

    public function test_a_request_of_a_lost_worker_keeps_its_reservation(): void
    {
        $id = $this->submit();
        Http::preventStrayRequests();
        // As if the worker stopped here. The answer is never saved.
        Http::fake(fn () => throw new \Error('Worker lost'));
        $lost = fn () => DB::table('assistant_generations')->where('id', $id);
        $this->travelTo(now()->startOfSecond());
        app()->call([new ProcessAssistantGeneration($id), 'handle']);
        $lost()->update([
            'status' => 'running', 'error_code' => null, 'finished_at' => null,
            'lease_token' => (string) Str::uuid(), 'lease_expires_at' => now()->addSeconds(75),
        ]);
        DB::table('billing_ai_reservations')->update(['status' => 'reserved']);

        $this->artisan('assistant:dispatch')->assertSuccessful();
        $this->assertGeneration($id, 'running');

        $this->travel(75)->seconds();
        $this->artisan('assistant:dispatch')->assertSuccessful();
        $this->assertGeneration($id, 'unknown', 'WORKER_LEASE_EXPIRED');
        $this->assertDatabaseHas('billing_ai_reservations', ['node_execution_id' => $id, 'status' => 'unknown']);
        $this->assertGreaterThan(0, (int) DB::table('billing_usage_months')->value('ai_tokens_reserved'));
    }

    public function test_a_workflow_of_another_organization_cannot_be_reviewed(): void
    {
        $workflow = $this->workflow();
        $stranger = User::factory()->create();
        $other = app(OrganizationService::class)->createForUser($stranger, 'Other');
        $key = AiCredential::create([
            'organization_id' => $other->id, 'created_by' => $stranger->id,
            'provider' => 'openai', 'name' => 'Key', 'api_key' => 'OTHER-KEY', 'enabled' => true,
        ]);
        $request = $this->request(['credential_id' => $key->id]);

        // Its own key works, so only the workflow is refused.
        $this->api('POST', '/generations', $request, $stranger, $other)->assertAccepted();

        foreach (['review', 'optimize'] as $mode) {
            $this->api('POST', '/generations', [
                ...$request, 'mode' => $mode, 'workflow_id' => $workflow->id, 'expected_revision' => $workflow->revision,
            ], $stranger, $other)->assertNotFound();
        }
    }

    public function test_optimizing_leaves_the_original_as_it_is(): void
    {
        $workflow = $this->workflow();
        $original = fn () => (array) DB::table('workflows')->where('id', $workflow->id)->first();
        $before = $original();
        $id = $this->submit(['mode' => 'optimize', 'workflow_id' => $workflow->id, 'expected_revision' => $workflow->revision]);
        $this->process($id, $this->answer());

        $copy = $this->api('POST', "/generations/{$id}/apply")->assertCreated()->json('data.workflow_id');

        $this->assertNotSame($workflow->id, $copy);
        $this->assertSame($before, $original());
    }

    public function test_an_unfinished_node_cannot_be_published_after_an_import(): void
    {
        $id = $this->submit();
        $answer = $this->answer();
        $this->process($id, $this->answer([
            'nodes' => [$answer['nodes'][0], [...$answer['nodes'][2], 'type' => 'filter'], $answer['nodes'][3]],
            'edges' => [['source' => 'start', 'target' => 'sum', 'branch' => 'default'], $answer['edges'][3]],
        ]));
        $draft = Workflow::find($this->api('POST', "/generations/{$id}/apply")->assertCreated()->json('data.workflow_id'));
        $portable = app(PortableWorkflow::class);
        $service = app(WorkflowService::class);
        $import = $service->create($this->company->id, $this->owner->id, ['name' => 'Import'])->fresh();
        $import = $service->updateDraft($import, $portable->unpack($portable->package($draft->draft_definition)), $import->revision);

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('This node has to be configured.');

        $service->publish($import, $this->owner->id, $import->revision);
    }
}
