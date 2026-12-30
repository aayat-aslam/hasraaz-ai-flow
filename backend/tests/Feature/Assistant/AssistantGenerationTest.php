<?php

namespace Tests\Feature\Assistant;

use App\Contracts\Assistant\AssistantProvider;
use App\Models\AiCredential;
use App\Models\User;
use App\Services\Assistant\AssistantDraftService;
use App\Services\Assistant\AssistantGenerationProcessor;
use App\Services\Assistant\AssistantGenerationService;
use App\Services\OrganizationService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Mockery;
use Tests\TestCase;

final class AssistantGenerationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // A new organization needs the owner role.
        $this->seed(RolePermissionSeeder::class);
    }

    private function fixture(): array
    {
        $user = User::factory()->create();

        app(OrganizationService::class)
            ->createForUser(
                $user,

                'Assistant Test '.Str::random(8)
            );

        $organizationId = DB::table(
            'organization_members'
        )
            ->where('user_id', $user->id)
            ->value('organization_id');

        $modelId = DB::table('ai_models')
            ->insertGetId([
                'provider' => 'openai',

                'model' => 'assistant-test-model',

                'name' => 'Assistant Test Model',

                'supports_structured_output' => true,

                'max_output_tokens' => 4096,

                'input_price_micros_per_million' => 1000000,

                'output_price_micros_per_million' => 2000000,

                'enabled' => true,

                'created_at' => now(),

                'updated_at' => now(),
            ]);

        $credential = AiCredential::create([
            'id' => (string) Str::uuid(),

            'organization_id' => $organizationId,

            'created_by' => $user->id,

            'provider' => 'openai',

            'name' => 'Test credential',

            'api_key' => 'fake-test-key',

            'enabled' => true,
        ]);

        $request = [
            'mode' => 'generate',

            'prompt' => 'Generate a text workflow.',

            'model_id' => $modelId,

            'credential_id' => $credential->id,

            'confirmed' => true,
        ];

        return [
            $user,

            $organizationId,

            $request,
        ];
    }

    private function validResponse(): array
    {
        return [
            'text' => json_encode([
                'title' => 'Generated workflow',

                'summary' => 'Return input data.',

                'nodes' => [
                    [
                        'key' => 'start',

                        'type' => 'trigger',

                        'label' => 'Start',

                        'configuration_hint' => 'Provide input.',
                    ],

                    [
                        'key' => 'end',

                        'type' => 'output',

                        'label' => 'End',

                        'configuration_hint' => 'Return output.',
                    ],
                ],

                'edges' => [
                    [
                        'source' => 'start',

                        'target' => 'end',

                        'branch' => 'default',
                    ],
                ],

                'recommendations' => [],
            ]),

            'complete' => true,

            'input_tokens' => 100,

            'output_tokens' => 50,

            'response_id' => 'resp_test',
        ];
    }

    private function submitFixture(
        array $fixture
    ): string {
        [$user, $org, $request] = $fixture;

        return app(
            AssistantGenerationService::class
        )->submit(
            $org,

            $user,

            $request,

            (string) Str::uuid()
        )['id'];
    }

    public function test_generation_request_is_idempotent(): void
    {
        [$user, $org, $request] = $this->fixture();

        $key = (string) Str::uuid();

        $service = app(
            AssistantGenerationService::class
        );

        $first = $service->submit(
            $org,

            $user,

            $request,

            $key
        );

        $second = $service->submit(
            $org,

            $user,

            $request,

            $key
        );

        $this->assertSame(
            $first['id'],

            $second['id']
        );

        $this->assertTrue(
            $second['replayed']
        );
    }

    public function test_the_provider_gets_the_location_of_the_credential(): void
    {
        $fixture = $this->fixture();

        DB::table('ai_models')->update(['provider' => 'aws']);
        AiCredential::query()->update(['provider' => 'aws', 'location' => 'ap-south-1']);

        $id = $this->submitFixture($fixture);

        $provider = Mockery::mock(AssistantProvider::class);
        $provider->shouldReceive('generate')
            ->once()
            ->withArgs(fn (...$arguments) => $arguments[0] === 'aws' && $arguments[7] === 'ap-south-1')
            ->andReturn($this->validResponse());
        $this->app->instance(AssistantProvider::class, $provider);

        app(AssistantGenerationProcessor::class)->process($id);

        $this->assertDatabaseHas('assistant_generations', ['id' => $id, 'status' => 'completed']);
    }

    public function test_provider_call_is_not_repeated(): void
    {
        $fixture = $this->fixture();

        $id = $this->submitFixture($fixture);

        $provider = Mockery::mock(
            AssistantProvider::class
        );

        $provider->shouldReceive('generate')
            ->once()
            ->andReturn(
                $this->validResponse()
            );

        $this->app->instance(
            AssistantProvider::class,

            $provider
        );

        $processor = app(
            AssistantGenerationProcessor::class
        );

        $processor->process($id);

        $processor->process($id);

        $this->assertDatabaseHas(
            'assistant_generations',
            [
                'id' => $id,

                'status' => 'completed',

                'input_tokens' => 100,

                'output_tokens' => 50,

                'estimated_cost_micros' => 200,
            ]
        );

        $this->assertDatabaseHas(
            'billing_ai_reservations',
            [
                'node_execution_id' => $id,

                'subject_type' => 'assistant_generation',

                'status' => 'settled',

                'actual_tokens' => 150,

                'actual_cost_micros' => 200,
            ]
        );
    }

    public function test_invalid_graph_still_accounts_for_usage(): void
    {
        $id = $this->submitFixture(
            $this->fixture()
        );

        $provider = Mockery::mock(
            AssistantProvider::class
        );

        $provider->shouldReceive('generate')
            ->once()
            ->andReturn([
                ...$this->validResponse(),

                'text' => '{"invalid":true}',
            ]);

        $this->app->instance(
            AssistantProvider::class,

            $provider
        );

        app(
            AssistantGenerationProcessor::class
        )->process($id);

        $this->assertDatabaseHas(
            'assistant_generations',
            [
                'id' => $id,

                'status' => 'rejected',

                'estimated_cost_micros' => 200,
            ]
        );

        $this->assertDatabaseHas(
            'billing_ai_reservations',
            [
                'node_execution_id' => $id,

                'status' => 'settled',
            ]
        );
    }

    public function test_unknown_provider_outcome_retains_reservation(): void
    {
        $id = $this->submitFixture(
            $this->fixture()
        );

        $provider = Mockery::mock(
            AssistantProvider::class
        );

        $provider->shouldReceive('generate')
            ->once()
            ->andThrow(
                new \RuntimeException(
                    'Simulated timeout'
                )
            );

        $this->app->instance(
            AssistantProvider::class,

            $provider
        );

        app(
            AssistantGenerationProcessor::class
        )->process($id);

        $this->assertDatabaseHas(
            'assistant_generations',
            [
                'id' => $id,

                'status' => 'unknown',
            ]
        );

        $this->assertDatabaseHas(
            'billing_ai_reservations',
            [
                'node_execution_id' => $id,

                'status' => 'unknown',
            ]
        );
    }

    public function test_generation_creates_draft_only_when_applied(): void
    {
        $fixture = $this->fixture();

        [$user, $org] = $fixture;

        $id = $this->submitFixture($fixture);

        $provider = Mockery::mock(
            AssistantProvider::class
        );

        $provider->shouldReceive('generate')
            ->once()
            ->andReturn(
                $this->validResponse()
            );

        $this->app->instance(
            AssistantProvider::class,

            $provider
        );

        $before = DB::table('workflows')->count();

        app(
            AssistantGenerationProcessor::class
        )->process($id);

        $this->assertDatabaseCount(
            'workflows',

            $before
        );

        $service = app(
            AssistantDraftService::class
        );

        $first = $service->apply(
            $org,

            $user,

            $id
        );

        $second = $service->apply(
            $org,

            $user,

            $id
        );

        $this->assertSame(
            $first['workflow_id'],

            $second['workflow_id']
        );

        $this->assertTrue(
            $second['replayed']
        );

        $this->assertDatabaseHas(
            'workflows',
            [
                'id' => $first['workflow_id'],

                'organization_id' => $org,

                'status' => 'draft',

                'published_version_id' => null,
            ]
        );
    }
}
