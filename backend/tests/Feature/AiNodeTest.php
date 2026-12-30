<?php

namespace Tests\Feature;

use App\Models\AiCall;
use App\Models\AiCredential;
use App\Models\AiModel;
use App\Models\NodeExecution;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\Role;
use App\Models\User;
use App\Models\Workflow;
use App\Models\WorkflowExecution;
use App\Services\Execution\ExecutionEngine;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AiNodeTest extends TestCase
{
    use RefreshDatabase;

    private const KEY = 'test-key-123456';

    private User $user;

    private Organization $organization;

    private AiCredential $credential;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
        Http::preventStrayRequests();

        [$this->user, $this->organization] = $this->createOwner('main');
        $this->actingAs($this->user, 'api');

        foreach (['openai', 'anthropic', 'gemini'] as $provider) {
            AiModel::create([
                'provider' => $provider,
                'model' => 'model-1',
                'name' => 'Model 1',
                'supports_structured_output' => true,
                'max_output_tokens' => 1000,
                'input_price_micros_per_million' => 1000000,
                'output_price_micros_per_million' => 2000000,
            ]);
        }

        $this->credential = $this->createCredential('anthropic');
    }

    #[DataProvider('providers')]
    public function test_each_provider_answers(
        string $provider,
        string $header,
        string $headerValue,
        array $response
    ): void {
        Http::fake(['*' => Http::response($response)]);
        $credential = $this->createCredential($provider);

        $id = $this->startRun([
            'provider' => $provider,
            'credential_id' => $credential->id,
        ]);

        $this->assertSame('succeeded', WorkflowExecution::find($id)->status);
        $this->assertSame('Hello', $this->node($id)->output_data['value']);

        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request) => $request->hasHeader($header, $headerValue));

        $call = AiCall::sole();
        $this->assertSame('completed', $call->status);
        $this->assertSame(100, $call->input_tokens);
        $this->assertSame(50, $call->output_tokens);
        $this->assertSame(200, $call->estimated_cost_micros);
    }

    public static function providers(): array
    {
        return [
            'openai' => ['openai', 'Authorization', 'Bearer '.self::KEY, [
                'status' => 'completed',
                'output' => [['type' => 'message', 'content' => [
                    ['type' => 'output_text', 'text' => 'Hello'],
                ]]],
                'usage' => ['input_tokens' => 100, 'output_tokens' => 50],
            ]],
            'anthropic' => ['anthropic', 'Authorization', 'Bearer '.self::KEY, self::answer('Hello')],
            'gemini' => ['gemini', 'x-goog-api-key', self::KEY, [
                'candidates' => [[
                    'finishReason' => 'STOP',
                    'content' => ['parts' => [['text' => 'Hello']]],
                ]],
                'usageMetadata' => ['promptTokenCount' => 100, 'totalTokenCount' => 150],
            ]],
        ];
    }

    public function test_a_run_uses_the_region_of_the_credential(): void
    {
        AiModel::create([
            'provider' => 'aws',
            'model' => 'openai.gpt-oss-120b-1:0',
            'name' => 'GPT-OSS',
            'max_output_tokens' => 1000,
            'input_price_micros_per_million' => 1000000,
            'output_price_micros_per_million' => 2000000,
        ]);
        $credential = $this->createCredential('aws');
        $credential->update(['location' => 'ap-south-1']);

        Http::fake(['https://bedrock-runtime.ap-south-1.amazonaws.com/*' => Http::response([
            'choices' => [['finish_reason' => 'stop', 'message' => ['content' => 'Hello']]],
            'usage' => ['prompt_tokens' => 100, 'completion_tokens' => 50],
        ])]);

        $id = $this->startRun([
            'provider' => 'aws',
            'model' => 'openai.gpt-oss-120b-1:0',
            'credential_id' => $credential->id,
        ]);

        $this->assertSame('Hello', $this->node($id)->output_data['value']);
        $this->assertSame(200, AiCall::sole()->estimated_cost_micros);
    }

    public function test_json_answer_is_checked_against_the_fields(): void
    {
        $json = [
            'response_format' => 'json',
            'schema_fields' => '{"score":"integer"}',
        ];

        Http::fakeSequence()
            ->pushResponse(Http::response(self::answer('{"score":5}')))
            ->pushResponse(Http::response(self::answer('{"score":"five"}')));

        $this->assertSame(
            ['score' => 5],
            $this->node($this->startRun($json))->output_data['value']
        );

        $id = $this->startRun($json);
        $this->assertStringContainsString(
            'not in the expected format',
            $this->node($id)->error_message
        );
    }

    public function test_output_limit_defaults_to_the_model_limit(): void
    {
        Http::fake(['*' => Http::response(self::answer('Hello'))]);

        $this->startRun();
        $this->startRun(['max_output_tokens' => 300]);

        $limits = Http::recorded()->map(fn ($pair) => $pair[0]['max_tokens']);
        $this->assertSame([1000, 300], $limits->all());
    }

    #[DataProvider('failures')]
    public function test_failure_tells_the_user_why(
        int $status,
        array $body,
        string $callStatus,
        string $message
    ): void {
        Http::fake(['*' => Http::response($body, $status)]);

        $id = $this->startRun();

        $this->assertSame($message, $this->node($id)->error_message);
        $this->assertSame(
            "\"Reply\": {$message}",
            WorkflowExecution::find($id)->error_message
        );
        $this->assertSame($callStatus, AiCall::sole()->status);
        Http::assertSentCount(1);
    }

    public static function failures(): array
    {
        return [
            'bad key' => [401, ['error' => 'secret'], 'rejected', 'The AI provider rejected the API key. Check the credential.'],
            'no credit' => [402, [], 'rejected', 'Your account with the AI provider has no credit left, or its plan does not include this.'],
            'unknown model' => [404, [], 'rejected', 'The AI provider does not offer this model to your account.'],
            'bad request' => [400, [], 'rejected', 'The AI provider rejected the request. Check the model and its settings.'],
            'outage' => [500, [], 'unknown', 'The AI provider gave no usable answer. The request may have been processed, so it was not sent again.'],
            'cut off' => [200, ['stop_reason' => 'max_tokens'] + self::answer('Hel'), 'failed', 'The answer was cut off at the output token limit. Raise the limit or ask for a shorter answer.'],
            'refused' => [200, ['stop_reason' => 'refusal'] + self::answer('No'), 'failed', 'The AI model declined to answer.'],
            'empty' => [200, self::answer(''), 'failed', 'The AI answer was empty, too large or not in the expected format.'],
        ];
    }

    public function test_lost_connection_is_not_sent_again(): void
    {
        Http::fake(fn () => throw new ConnectionException('timeout'));

        $id = $this->startRun();

        $this->assertSame('failed', $this->node($id)->status);
        $this->assertSame('unknown', AiCall::sole()->status);
    }

    public function test_provider_rate_limit_is_retried_when_it_says(): void
    {
        Http::fakeSequence()
            ->pushResponse(Http::response([], 429, ['Retry-After' => '40']))
            ->pushResponse(Http::response(self::answer('Hello')));

        $id = $this->startRun();
        $this->assertSame('retry_wait', $this->node($id)->status);

        $this->travel(30)->seconds();
        $this->artisan('workflow:dispatch');
        Http::assertSentCount(1);

        $this->travel(11)->seconds();
        $this->artisan('workflow:dispatch');

        $this->assertSame('succeeded', WorkflowExecution::find($id)->status);
        $this->assertSame('completed', AiCall::sole()->status);
        $this->assertNull(AiCall::sole()->error_code);
    }

    public function test_provider_rate_limit_fails_after_three_attempts(): void
    {
        Http::fake(['*' => Http::response([], 429)]);

        $id = $this->startRun();

        for ($i = 0; $i < 4; $i++) {
            $this->travel(61)->seconds();
            $this->artisan('workflow:dispatch');
        }

        Http::assertSentCount(3);
        $this->assertSame(
            "The AI provider's rate limit or quota was reached.",
            $this->node($id)->error_message
        );
        $this->assertSame('failed', WorkflowExecution::find($id)->status);
    }

    public function test_own_rate_limit_waits_without_using_attempts(): void
    {
        config(['ai.requests_per_minute' => 1]);
        Http::fake(['*' => Http::response(self::answer('Hello'))]);
        $this->travelTo(now()->startOfMinute()->addSeconds(5));

        $ids = [];

        for ($i = 0; $i < 6; $i++) {
            $ids[] = $this->startRun();
        }

        $this->assertSame(
            ["Waiting for your organization's AI request limit.", 'retry_wait', 0],
            array_values($this->node($ids[5])->only('error_message', 'status', 'attempts'))
        );

        // One request each minute, so the last one waits five windows.
        for ($i = 0; $i < 5; $i++) {
            $this->travel(61)->seconds();
            $this->artisan('workflow:dispatch');
        }

        Http::assertSentCount(6);
        $this->assertSame(
            6,
            WorkflowExecution::where('status', 'succeeded')->count()
        );
    }

    public function test_saved_answer_is_reused_after_a_worker_dies(): void
    {
        Http::fake();
        $node = $this->abandonedNode('completed', ['value' => 'Saved']);

        $this->recover($node);

        Http::assertNothingSent();
        $this->assertSame('Saved', $node->fresh()->output_data['value']);
    }

    public function test_unfinished_request_is_not_sent_again(): void
    {
        Http::fake();
        $node = $this->abandonedNode('started');

        $this->recover($node);

        Http::assertNothingSent();
        $this->assertSame('failed', $node->fresh()->status);
        $this->assertStringContainsString(
            'it was not sent again',
            $node->fresh()->error_message
        );
        $this->assertSame('unknown', AiCall::sole()->status);
    }

    public function test_running_ai_node_can_be_cancelled(): void
    {
        $node = $this->abandonedNode('started');

        $this->postJson(
            "/api/v1/executions/{$node->execution_id}/cancel",
            [],
            $this->headers()
        )
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled');
    }

    public function test_disconnected_credential_fails_a_waiting_run(): void
    {
        Http::fake();
        Queue::fake();
        $id = $this->startRun();
        $this->credential->update(['enabled' => false, 'api_key' => null]);

        app(ExecutionEngine::class)->executeNode($this->node($id, 't')->id);
        app(ExecutionEngine::class)->executeNode($this->node($id)->id);

        Http::assertNothingSent();
        $this->assertStringContainsString(
            'credential was disconnected',
            $this->node($id)->error_message
        );
    }

    #[DataProvider('unpublishable')]
    public function test_unusable_ai_node_cannot_be_published(
        array $data,
        string $message
    ): void {
        $this->publish($this->workflow($data))
            ->assertUnprocessable()
            ->assertJsonPath('message', "\"Reply\": {$message}");
    }

    public static function unpublishable(): array
    {
        return [
            'no credential' => [['credential_id' => null], 'Choose an AI credential.'],
            'other provider' => [['provider' => 'openai'], 'The AI credential was disconnected or does not match the provider.'],
            'unknown model' => [['model' => 'other'], 'The AI model is not in the approved catalog.'],
            'above the model limit' => [['max_output_tokens' => 1001], 'Output limit exceeds the model catalog limit.'],
            'no fields' => [['response_format' => 'json'], 'Enter the fields the JSON answer should have.'],
        ];
    }

    public function test_credential_of_another_organization_cannot_be_used(): void
    {
        [, $other] = $this->createOwner('other');
        $this->credential->update(['organization_id' => $other->id]);

        $this->publish($this->workflow())->assertUnprocessable();
    }

    public function test_api_key_is_encrypted_and_never_returned(): void
    {
        $id = $this->postJson('/api/v1/ai/credentials', [
            'provider' => 'openai',
            'name' => 'Main key',
            'api_key' => 'sk-very-secret-key',
        ], $this->headers())
            ->assertCreated()
            ->assertDontSee('sk-very-secret-key')
            ->json('data.id');

        $stored = DB::table('ai_credentials')->where('id', $id)->value('api_key');
        $this->assertStringNotContainsString('sk-very-secret-key', $stored);

        $this->getJson('/api/v1/ai/credentials', $this->headers())
            ->assertOk()
            ->assertDontSee('sk-very-secret-key');

        $this->putJson("/api/v1/ai/credentials/{$id}/rotate", [
            'api_key' => 'sk-second-secret',
        ], $this->headers())->assertOk();
        $this->assertSame('sk-second-secret', AiCredential::find($id)->api_key);

        $this->deleteJson("/api/v1/ai/credentials/{$id}", [], $this->headers())
            ->assertOk();
        $this->assertNull(AiCredential::find($id)->api_key);
    }

    public function test_member_can_list_but_not_manage_credentials(): void
    {
        $this->user->memberships()->update([
            'role_id' => Role::where('slug', 'member')->value('id'),
        ]);

        $path = '/api/v1/ai/credentials';

        $this->getJson($path, $this->headers())->assertOk();
        $this->getJson('/api/v1/ai/models', $this->headers())->assertOk();
        $this->postJson($path, [], $this->headers())->assertForbidden();
        $this->putJson("{$path}/{$this->credential->id}/rotate", [], $this->headers())->assertForbidden();
        $this->deleteJson("{$path}/{$this->credential->id}", [], $this->headers())->assertForbidden();
        $this->getJson('/api/v1/ai/usage', $this->headers())->assertForbidden();
    }

    public function test_other_organizations_see_no_credentials_or_usage(): void
    {
        Http::fake(['*' => Http::response(self::answer('Hello'))]);
        $this->startRun();

        [$user, $this->organization] = $this->createOwner('other');
        $this->actingAs($user, 'api');

        $this->getJson('/api/v1/ai/credentials', $this->headers())
            ->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/ai/usage', $this->headers())
            ->assertOk()->assertJsonCount(0, 'data')
            ->assertJsonPath('summary.calls', 0)
            ->assertJsonPath('summary.estimated_cost_micros', 0);
        $this->deleteJson("/api/v1/ai/credentials/{$this->credential->id}", [], $this->headers())
            ->assertNotFound();
    }

    public function test_usage_names_the_workflow_and_adds_up_all_calls(): void
    {
        Http::fakeSequence()
            ->push(self::answer('Hello'))
            ->push(self::answer('Again'))
            ->push([], 401)
            ->push([], 500);

        $first = $this->startRun();
        $this->startRun();
        $this->startRun();
        $this->startRun();

        AiCall::where('execution_id', $first)
            ->update(['estimated_cost_micros' => 2500]);
        AiCall::where('execution_id', '!=', $first)
            ->update(['estimated_cost_micros' => null]);

        // An archived workflow keeps its name in the history.
        $workflow = WorkflowExecution::find($first)->workflow;
        $workflow->delete();

        $response = $this->getJson('/api/v1/ai/usage', $this->headers())
            ->assertOk()
            ->assertJsonCount(4, 'data')
            ->assertJsonMissingPath('data.0.result_payload')
            ->assertJsonPath('summary', [
                'calls' => 4,
                'completed' => 2,
                'input_tokens' => 200,
                'output_tokens' => 100,
                'estimated_cost_micros' => 2500,
                // One answer without a price and one unconfirmed call. The
                // rejected call was never processed.
                'without_cost' => 2,
            ]);

        $this->assertSame(
            $workflow->name,
            collect($response->json('data'))
                ->firstWhere('execution_id', $first)['workflow_name']
        );
    }

    private function month(): array
    {
        $month = DB::table('billing_usage_months')->sole();

        return [
            'used' => [(int) $month->ai_tokens_used, (int) $month->ai_cost_used_micros],
            'reserved' => [(int) $month->ai_tokens_reserved, (int) $month->ai_cost_reserved_micros],
        ];
    }

    public function test_real_usage_replaces_what_was_reserved(): void
    {
        Http::fake(function () {
            // While the provider works, the most it could use is held back.
            $this->assertGreaterThan(1000, $this->month()['reserved'][0]);

            return Http::response(self::answer('Hello'));
        });

        $this->startRun();

        $this->assertSame(['used' => [150, 200], 'reserved' => [0, 0]], $this->month());
    }

    public function test_a_retry_after_a_rate_limit_is_counted_once(): void
    {
        Http::fakeSequence()
            ->pushResponse(Http::response([], 429, ['Retry-After' => '40']))
            ->pushResponse(Http::response(self::answer('Hello')));

        $id = $this->startRun();
        $this->assertSame(['used' => [0, 0], 'reserved' => [0, 0]], $this->month());

        $this->travel(41)->seconds();
        $this->artisan('workflow:dispatch');

        $this->assertSame('succeeded', WorkflowExecution::find($id)->status);
        $this->assertSame(['used' => [150, 200], 'reserved' => [0, 0]], $this->month());
    }

    public function test_an_unknown_outcome_keeps_the_reservation(): void
    {
        Http::fake(fn () => throw new ConnectionException('timeout'));

        $this->startRun();

        $this->assertSame([0, 0], $this->month()['used']);
        $this->assertGreaterThan(1000, $this->month()['reserved'][0]);
        $this->assertSame('unknown', DB::table('billing_ai_reservations')->value('status'));
    }

    public function test_nothing_is_sent_beyond_the_ai_limits(): void
    {
        Http::fake(['*' => Http::response(self::answer('Hello'))]);
        $plan = fn () => DB::table('billing_plans')->where('code', 'trial');

        foreach ([
            ['ai_token_limit', 'Monthly AI token quota exceeded.'],
            ['ai_cost_limit_micros', 'Monthly estimated AI cost budget exceeded.'],
        ] as [$limit, $message]) {
            $before = $plan()->value($limit);
            $plan()->update([$limit => 1000]);

            $node = $this->node($this->startRun());

            $this->assertSame('failed', $node->status);
            $this->assertSame($message, $node->error_message);
            $plan()->update([$limit => $before]);
        }

        Http::assertNothingSent();
        $this->assertSame(0, AiCall::count());
        $this->assertSame([0, 0], $this->month()['reserved']);
    }

    public function test_a_model_without_a_price_is_not_used(): void
    {
        Http::fake(['*' => Http::response(self::answer('Hello'))]);
        AiModel::query()->update(['input_price_micros_per_million' => null]);

        $this->assertSame(
            'Model pricing is required for budget enforcement.',
            $this->node($this->startRun())->error_message
        );
        Http::assertNothingSent();
    }

    private static function answer(string $text): array
    {
        return [
            'id' => 'msg_1',
            'content' => [['type' => 'text', 'text' => $text]],
            'stop_reason' => 'end_turn',
            'usage' => ['input_tokens' => 100, 'output_tokens' => 50],
        ];
    }

    private function createOwner(string $slug): array
    {
        $user = User::factory()->create();

        $organization = Organization::create([
            'name' => $slug,
            'slug' => $slug,
            'owner_id' => $user->id,
            'status' => 'active',
        ]);

        OrganizationMember::create([
            'organization_id' => $organization->id,
            'user_id' => $user->id,
            'role_id' => Role::where('slug', 'owner')->value('id'),
            'status' => 'active',
            'joined_at' => now(),
        ]);

        return [$user, $organization];
    }

    private function createCredential(string $provider): AiCredential
    {
        return AiCredential::create([
            'organization_id' => $this->organization->id,
            'created_by' => $this->user->id,
            'provider' => $provider,
            'name' => 'Key',
            'api_key' => self::KEY,
            'enabled' => true,
        ]);
    }

    private function headers(): array
    {
        return ['X-Organization-Id' => $this->organization->id];
    }

    private function workflow(array $data = []): Workflow
    {
        $node = fn (string $id, string $type, array $data = []) => [
            'id' => $id,
            'type' => $type,
            'position' => ['x' => 0, 'y' => 0],
            'data' => $data,
        ];

        return Workflow::create([
            'organization_id' => $this->organization->id,
            'created_by' => $this->user->id,
            'name' => (string) Str::uuid(),
            'status' => 'draft',
            'draft_definition' => [
                'nodes' => [
                    $node('t', 'trigger'),
                    $node('ai', 'ai', $data + [
                        'label' => 'Reply',
                        'provider' => 'anthropic',
                        'model' => 'model-1',
                        'prompt' => 'Answer.',
                        'credential_id' => $this->credential->id,
                    ]),
                    $node('o', 'output'),
                ],
                'edges' => [
                    ['id' => 'e1', 'source' => 't', 'target' => 'ai'],
                    ['id' => 'e2', 'source' => 'ai', 'target' => 'o'],
                ],
                'settings' => [],
            ],
        ]);
    }

    private function publish(Workflow $workflow): TestResponse
    {
        return $this->postJson(
            "/api/v1/workflows/{$workflow->id}/publish",
            ['revision' => 0],
            $this->headers()
        );
    }

    /**
     * Publish and start a workflow, and return the run's ID.
     */
    private function startRun(array $data = []): string
    {
        $workflow = $this->workflow($data);
        $this->publish($workflow)->assertCreated();

        return $this->postJson(
            "/api/v1/workflows/{$workflow->id}/executions",
            ['input' => ['question' => 'Hi']],
            $this->headers() + ['Idempotency-Key' => (string) Str::uuid()]
        )->assertAccepted()->json('data.id');
    }

    private function node(string $executionId, string $key = 'ai'): NodeExecution
    {
        return NodeExecution::query()
            ->where('execution_id', $executionId)
            ->where('node_key', $key)
            ->firstOrFail();
    }

    /**
     * An AI node whose worker died after recording its request.
     */
    private function abandonedNode(
        string $callStatus,
        ?array $result = null
    ): NodeExecution {
        Queue::fake();

        $id = $this->startRun();
        app(ExecutionEngine::class)->executeNode($this->node($id, 't')->id);

        $node = $this->node($id);
        $node->update([
            'status' => 'running',
            'attempts' => 1,
            'lease_token' => (string) Str::uuid(),
            'lease_expires_at' => now()->addSeconds(ExecutionEngine::LEASE_SECONDS),
        ]);

        AiCall::create([
            'organization_id' => $this->organization->id,
            'execution_id' => $id,
            'node_execution_id' => $node->id,
            'credential_id' => $this->credential->id,
            'provider' => 'anthropic',
            'model' => 'model-1',
            'status' => $callStatus,
            'result_payload' => $result,
        ]);

        return $node;
    }

    private function recover(NodeExecution $node): void
    {
        $engine = app(ExecutionEngine::class);

        $this->travel(ExecutionEngine::LEASE_SECONDS + 1)->seconds();
        $engine->executeNode($node->id);
        $this->travel(6)->seconds();
        $engine->executeNode($node->id);
    }
}
