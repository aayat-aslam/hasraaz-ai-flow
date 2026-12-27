<?php

namespace Tests\Feature;

use App\Models\AiCall;
use App\Models\AiCredential;
use App\Models\AiModel;
use App\Models\User;
use App\Models\Workflow;
use App\Models\WorkflowVersion;
use App\Services\Execution\ExecutionEngine;
use App\Services\OrganizationService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class AiWorkflowExecutionTest extends TestCase
{
    use RefreshDatabase;

    public function test_ai_node_executes_once_and_records_usage(): void
    {
        $this->seed(RolePermissionSeeder::class);

        $user = User::factory()->create();

        $organization = app(OrganizationService::class)
            ->createForUser($user, 'AI Workflows');

        $credential = AiCredential::create([
            'organization_id' => $organization->id,
            'created_by' => $user->id,
            'provider' => 'openai',
            'name' => 'Test Connection',
            'api_key' => 'fake-test-key',
        ]);

        AiModel::create([
            'provider' => 'openai',
            'model' => 'test-model',
            'name' => 'Test Model',
            'enabled' => true,
            'supports_structured_output' => true,
            'max_output_tokens' => 512,
            'input_price_micros_per_million' => 2000000,
            'output_price_micros_per_million' => 8000000,
        ]);

        $definition = [
            'nodes' => [
                [
                    'id' => 'trigger',
                    'type' => 'trigger',
                    'position' => ['x' => 0, 'y' => 0],
                    'data' => [
                        'label' => 'Trigger',
                        'mode' => 'manual',
                    ],
                ],
                [
                    'id' => 'ai',
                    'type' => 'ai',
                    'position' => ['x' => 250, 'y' => 0],
                    'data' => [
                        'label' => 'AI',
                        'provider' => 'openai',
                        'model' => 'test-model',
                        'prompt' => 'Classify input',
                        'credential_id' => $credential->id,
                        'max_output_tokens' => '512',
                        'response_format' => 'json',
                        'schema_fields' =>
                            '{"category":"string"}',
                    ],
                ],
                [
                    'id' => 'output',
                    'type' => 'output',
                    'position' => ['x' => 500, 'y' => 0],
                    'data' => ['label' => 'Output'],
                ],
            ],

            'edges' => [
                [
                    'id' => 'e1',
                    'source' => 'trigger',
                    'target' => 'ai',
                ],
                [
                    'id' => 'e2',
                    'source' => 'ai',
                    'target' => 'output',
                ],
            ],

            'settings' => [],
        ];

        $workflow = Workflow::create([
            'organization_id' => $organization->id,
            'created_by' => $user->id,
            'name' => 'AI Workflow',
            'status' => 'draft',
            'revision' => 0,
            'draft_definition' => $definition,
        ]);

        $version = WorkflowVersion::create([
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

        $workflow->update([
            'published_version_id' => $version->id,
            'published_at' => now(),
            'status' => 'published',
        ]);

        Http::preventStrayRequests();

        Http::fake([
            'https://api.openai.com/v1/responses' =>
                Http::response([
                    'id' => 'test-response',
                    'status' => 'completed',

                    'output' => [
                        [
                            'type' => 'message',

                            'content' => [
                                [
                                    'type' => 'output_text',
                                    'text' =>
                                        '{"category":"sales"}',
                                ],
                            ],
                        ],
                    ],

                    'usage' => [
                        'input_tokens' => 1000,
                        'output_tokens' => 500,
                    ],
                ], 200),
        ]);

        $engine = app(ExecutionEngine::class);

        $result = $engine->start(
            $workflow,
            $user,
            ['message' => 'Purchase enquiry'],
            (string) Str::uuid()
        );

        $execution = $result['execution'];

        $trigger = $execution->nodes()
            ->where('node_key', 'trigger')
            ->firstOrFail();

        $ai = $execution->nodes()
            ->where('node_key', 'ai')
            ->firstOrFail();

        $output = $execution->nodes()
            ->where('node_key', 'output')
            ->firstOrFail();

        $engine->executeNode($trigger->id);

        $engine->executeNode($ai->id);

        // Duplicate worker delivery.
        $engine->executeNode($ai->id);

        $engine->executeNode($output->id);

        Http::assertSentCount(1);

        $this->assertEquals(
            'succeeded',
            $execution->fresh()->status
        );

        $this->assertSame(
            [
                'value' => [
                    'category' => 'sales',
                ],
            ],
            $output->fresh()->output_data
        );

        $call = AiCall::query()
            ->where('node_execution_id', $ai->id)
            ->firstOrFail();

        $this->assertEquals(
            'completed',
            $call->status
        );

        $this->assertSame(
            1000,
            $call->input_tokens
        );

        $this->assertSame(
            500,
            $call->output_tokens
        );

        $this->assertSame(
            6000,
            $call->estimated_cost_micros
        );
    }
}
