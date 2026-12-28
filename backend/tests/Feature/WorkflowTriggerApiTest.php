<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\Role;
use App\Models\User;
use App\Models\Workflow;
use App\Models\WorkflowExecution;
use App\Models\WorkflowTrigger;
use App\Models\WorkflowVersion;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class WorkflowTriggerApiTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private Organization $organization;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);

        $this->organization = $this->createOrganization('main');
        $this->user = $this->createMember($this->organization, 'admin');

        $this->actingAs($this->user, 'api');
    }

    public function test_signed_webhook_starts_the_workflow_without_a_login(): void
    {
        [$path, $secret] = $this->webhook();
        Auth::forgetGuards();

        $event = (string) Str::uuid();
        $id = $this->send($path, $secret, '{"name":" Sara "}', $event)
            ->assertAccepted()
            ->assertJsonPath('replayed', false)
            ->json('execution_id');

        $execution = WorkflowExecution::find($id);

        $this->assertSame('succeeded', $execution->status);
        $this->assertSame('webhook', $execution->trigger_type);
        $this->assertSame(['name' => ' Sara '], $execution->input_data);

        // The sender may deliver the same event again.
        $this->send($path, $secret, '{"name":" Sara "}', $event)
            ->assertAccepted()
            ->assertJsonPath('replayed', true)
            ->assertJsonPath('execution_id', $id);
        $this->assertDatabaseCount('workflow_executions', 1);
    }

    public function test_untrusted_webhooks_are_rejected(): void
    {
        [$path, $secret] = $this->webhook();

        $this->send($path, str_repeat('0', 64))->assertUnauthorized();
        $this->send($path, $secret, time: now()->subMinutes(6)->timestamp)
            ->assertUnauthorized();
        $this->postJson($path, ['a' => 1])->assertUnauthorized();
        $this->post($path, ['a' => 1])->assertStatus(415);
        $this->send($path, $secret, 'not json')->assertUnprocessable();
        $this->send('/api/v1/webhooks/workflows/' . Str::uuid(), $secret)
            ->assertNotFound();
        $this->send('/api/v1/webhooks/workflows/1', $secret)->assertNotFound();

        $this->assertDatabaseCount('workflow_executions', 0);
    }

    public function test_webhooks_are_rate_limited(): void
    {
        $path = '/api/v1/webhooks/workflows/' . Str::uuid();

        for ($i = 0; $i < 60; $i++) {
            $this->postJson($path)->assertNotFound();
        }

        $this->postJson($path)->assertTooManyRequests();
    }

    public function test_disabled_webhook_stops_working(): void
    {
        $workflow = $this->workflow('webhook');
        [$path, $secret] = $this->webhook($workflow);

        $this->deleteJson($this->url($workflow), [], $this->headers())->assertOk();

        $this->send($path, $secret)->assertNotFound();
        $this->getJson($this->url($workflow), $this->headers())
            ->assertOk()
            ->assertJsonPath('data.enabled', false);
    }

    public function test_secret_is_shown_once_and_stored_encrypted(): void
    {
        $workflow = $this->workflow('webhook');
        [, $secret] = $this->webhook($workflow);

        $this->assertStringNotContainsString(
            $secret,
            $this->getJson($this->url($workflow), $this->headers())
                ->assertOk()
                ->getContent()
        );
        $this->assertNotSame(
            $secret,
            WorkflowTrigger::query()->toBase()->value('secret')
        );
    }

    public function test_schedule_can_be_set(): void
    {
        $this->travelTo('2026-12-28 08:30:00');
        $workflow = $this->workflow('schedule');

        $this->putJson($this->url($workflow), [
            'kind' => 'schedule',
            'cron_expression' => '0 9 * * *',
        ], $this->headers())
            ->assertOk()
            ->assertJsonPath('secret', null)
            ->assertJsonPath('data.webhook_path', null)
            ->assertJsonPath('data.next_run_at', '2026-12-28T09:00:00+00:00');

        $this->putJson($this->url($workflow), [
            'kind' => 'schedule',
            'cron_expression' => 'every day',
        ], $this->headers())->assertJsonValidationErrors('cron_expression');
    }

    public function test_due_schedule_starts_once(): void
    {
        $this->travelTo('2026-12-28 08:30:00');
        $this->putJson($this->url($this->workflow('schedule')), [
            'kind' => 'schedule',
            'cron_expression' => '0 9 * * *',
        ], $this->headers())->assertOk();

        $this->artisan('workflow:dispatch-scheduled');
        $this->assertDatabaseCount('workflow_executions', 0);

        // Twice, as the scheduler may run it again in the same minute.
        $this->travelTo('2026-12-28 09:00:30');
        $this->artisan('workflow:dispatch-scheduled');
        $this->artisan('workflow:dispatch-scheduled');

        $execution = WorkflowExecution::sole();
        $this->assertSame('schedule', $execution->trigger_type);
        $this->assertSame('succeeded', $execution->status);
        $this->assertSame(
            '2026-12-29 09:00:00',
            WorkflowTrigger::sole()->next_run_at->toDateTimeString()
        );
    }

    public function test_schedules_are_checked_every_minute(): void
    {
        $event = collect(app(Schedule::class)->events())->first(
            fn ($event) => str_ends_with($event->command ?? '', 'workflow:dispatch-scheduled')
        );

        $this->assertSame('* * * * *', $event?->expression);
    }

    public function test_trigger_must_match_the_published_workflow(): void
    {
        $this->putJson(
            $this->url($this->workflow('manual')),
            ['kind' => 'webhook'],
            $this->headers()
        )->assertUnprocessable();

        $this->assertDatabaseCount('workflow_triggers', 0);
    }

    public function test_access_to_triggers(): void
    {
        $workflow = $this->workflow('webhook');
        $url = $this->url($workflow);

        $this->actingAs($this->createMember($this->organization, 'viewer'), 'api');
        $this->getJson($url, $this->headers())->assertOk();
        $this->putJson($url, ['kind' => 'webhook'], $this->headers())->assertForbidden();
        $this->deleteJson($url, [], $this->headers())->assertForbidden();

        $other = $this->createOrganization('other');
        $this->actingAs($this->createMember($other, 'admin'), 'api');
        $headers = ['X-Organization-Id' => $other->id];
        $this->getJson($url, $headers)->assertNotFound();
        $this->putJson($url, ['kind' => 'webhook'], $headers)->assertNotFound();
        $this->deleteJson($url, [], $headers)->assertNotFound();

        Auth::forgetGuards();
        $this->getJson($url, $this->headers())->assertUnauthorized();
    }

    /**
     * Set up a webhook and return its path and secret.
     */
    private function webhook(?Workflow $workflow = null): array
    {
        $response = $this->putJson(
            $this->url($workflow ?? $this->workflow('webhook')),
            ['kind' => 'webhook'],
            $this->headers()
        )->assertOk();

        return [$response->json('data.webhook_path'), $response->json('secret')];
    }

    private function send(
        string $path,
        string $secret,
        string $body = '{"a":1}',
        ?string $event = null,
        ?int $time = null
    ): TestResponse {
        $event ??= (string) Str::uuid();
        $time ??= now()->timestamp;

        return $this->call('POST', $path, server: [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_WEBHOOK_TIMESTAMP' => (string) $time,
            'HTTP_X_WEBHOOK_EVENT_ID' => $event,
            'HTTP_X_WEBHOOK_SIGNATURE' => hash_hmac(
                'sha256',
                "{$time}.{$event}.{$body}",
                $secret
            ),
        ], content: $body);
    }

    private function url(Workflow $workflow): string
    {
        return "/api/v1/workflows/{$workflow->id}/trigger";
    }

    private function headers(): array
    {
        return ['X-Organization-Id' => $this->organization->id];
    }

    private function workflow(string $triggerType): Workflow
    {
        $definition = [
            'nodes' => [
                ['id' => 't', 'type' => 'trigger', 'position' => ['x' => 0, 'y' => 0], 'data' => ['mode' => $triggerType, 'cron' => '0 9 * * *']],
                ['id' => 'o', 'type' => 'output', 'position' => ['x' => 0, 'y' => 0], 'data' => []],
            ],
            'edges' => [['id' => 'e', 'source' => 't', 'target' => 'o']],
            'settings' => [],
        ];

        $workflow = Workflow::create([
            'organization_id' => $this->organization->id,
            'created_by' => $this->user->id,
            'name' => (string) Str::uuid(),
            'status' => 'published',
            'draft_definition' => $definition,
        ]);

        $version = WorkflowVersion::create([
            'workflow_id' => $workflow->id,
            'version' => 1,
            'definition' => $definition,
            'checksum' => hash('sha256', json_encode($definition)),
            'created_by' => $this->user->id,
            'published_at' => now(),
        ]);

        $workflow->update(['published_version_id' => $version->id]);

        return $workflow;
    }

    private function createOrganization(string $slug): Organization
    {
        return Organization::create([
            'name' => $slug,
            'slug' => $slug,
            'owner_id' => User::factory()->create()->id,
            'status' => 'active',
        ]);
    }

    private function createMember(Organization $organization, string $role): User
    {
        $user = User::factory()->create();

        OrganizationMember::create([
            'organization_id' => $organization->id,
            'user_id' => $user->id,
            'role_id' => Role::where('slug', $role)->value('id'),
            'status' => 'active',
            'joined_at' => now(),
        ]);

        return $user;
    }
}
