<?php

namespace Tests\Feature;

use App\Models\AiCall;
use App\Models\AiCredential;
use App\Models\Organization;
use App\Models\User;
use App\Models\WorkflowExecution;
use App\Services\Execution\ExecutionEngine;
use App\Services\OrganizationService;
use App\Services\Workflow\WorkflowService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;
use Tests\TestCase;

class AiStreamTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Organization $organization;

    private WorkflowExecution $run;

    protected function setUp(): void
    {
        parent::setUp();

        // The stream waits a second between checks.
        Sleep::fake();

        $this->seed(RolePermissionSeeder::class);

        $this->user = User::factory()->create();
        $this->organization = app(OrganizationService::class)
            ->createForUser($this->user, 'Stream Company');

        $workflows = app(WorkflowService::class);
        $workflow = $workflows->create(
            $this->organization->id,
            $this->user->id,
            ['name' => 'Streamed']
        );

        $workflows->updateDraft($workflow, [
            'nodes' => [
                [
                    'id' => 'trigger',
                    'type' => 'trigger',
                    'position' => ['x' => 0, 'y' => 0],
                    'data' => ['mode' => 'manual'],
                ],
                [
                    'id' => 'output',
                    'type' => 'output',
                    'position' => ['x' => 300, 'y' => 0],
                    'data' => [],
                ],
            ],
            'edges' => [
                ['id' => 'e1', 'source' => 'trigger', 'target' => 'output'],
            ],
            'settings' => [],
        ], 0);

        $workflows->publish($workflow->fresh(), $this->user->id, 1);

        $this->run = app(ExecutionEngine::class)->start(
            $workflow->fresh(),
            $this->user,
            ['message' => 'private input'],
            (string) Str::uuid()
        )['execution'];

        $this->setStatus('running');
        $this->signIn($this->user, $this->organization);
    }

    private function signIn(User $user, Organization $organization): void
    {
        $this->actingAs($user, 'api')
            ->withHeader('X-Organization-Id', $organization->id);
    }

    private function setStatus(string $status): void
    {
        WorkflowExecution::whereKey($this->run->id)
            ->update(['status' => $status]);
    }

    private function url(): string
    {
        return "/api/v1/executions/{$this->run->id}/ai-stream";
    }

    private function stream(): string
    {
        return $this->get($this->url())->assertOk()->streamedContent();
    }

    /** The data of every status event, in order. */
    private function events(string $content): array
    {
        preg_match_all('/^event: ai_status\ndata: (.+)\n\n/m', $content, $found);

        return array_map(
            fn (string $data) => json_decode($data, true, flags: JSON_THROW_ON_ERROR),
            $found[1]
        );
    }

    public function test_finished_run_sends_its_calls_once_and_closes(): void
    {
        $this->setStatus('succeeded');

        $call = AiCall::create([
            'organization_id' => $this->organization->id,
            'execution_id' => $this->run->id,
            'node_execution_id' => $this->run->nodes()->value('id'),
            'credential_id' => AiCredential::create([
                'organization_id' => $this->organization->id,
                'created_by' => $this->user->id,
                'provider' => 'openai',
                'name' => 'Main key',
                'api_key' => 'fake-key-12345',
            ])->id,
            'provider' => 'openai',
            'model' => 'test-model',
            'status' => 'completed',
            'result_payload' => ['text' => 'private answer'],
            'estimated_cost_micros' => 6000,
        ]);

        $response = $this->get($this->url())->assertOk();
        $this->assertStringStartsWith(
            'text/event-stream',
            $response->headers->get('Content-Type')
        );

        // Exact, so answers, costs and other details can't slip in.
        $this->assertSame([[
            'execution_status' => 'succeeded',
            'calls' => [[
                'id' => $call->id,
                'node_execution_id' => $call->node_execution_id,
                'provider' => 'openai',
                'model' => 'test-model',
                'status' => 'completed',
                'error_code' => null,
            ]],
        ]], $this->events($response->streamedContent()));

        Sleep::assertNeverSlept();
    }

    public function test_status_change_is_sent_while_the_stream_is_open(): void
    {
        $waits = 0;

        Sleep::whenFakingSleep(function () use (&$waits) {
            if (++$waits === 2) {
                $this->setStatus('succeeded');
            }
        });

        $content = $this->stream();

        $this->assertSame(
            ['running', 'succeeded'],
            array_column($this->events($content), 'execution_status')
        );
        $this->assertSame(1, substr_count($content, ': heartbeat'));
        $this->assertSame(2, $waits);
    }

    public function test_unfinished_run_closes_after_twelve_checks(): void
    {
        $content = $this->stream();

        $this->assertCount(1, $this->events($content));
        $this->assertSame(11, substr_count($content, ': heartbeat'));
        Sleep::assertSleptTimes(12);
    }

    public function test_stream_closes_when_access_is_removed(): void
    {
        Sleep::whenFakingSleep(fn () => $this->user->memberships()
            ->update(['status' => 'inactive']));

        $this->stream();

        Sleep::assertSleptTimes(1);
    }

    public function test_other_organizations_and_bad_ids_get_not_found(): void
    {
        $this->get('/api/v1/executions/not-an-id/ai-stream')
            ->assertNotFound();

        $other = User::factory()->create();
        $this->signIn($other, app(OrganizationService::class)
            ->createForUser($other, 'Other Company'));

        $this->get($this->url())->assertNotFound();
    }
}
