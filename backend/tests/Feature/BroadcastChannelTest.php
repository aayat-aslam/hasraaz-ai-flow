<?php

namespace Tests\Feature;

use App\Events\ExecutionChanged;
use App\Models\Organization;
use App\Models\Role;
use App\Models\User;
use App\Models\WorkflowExecution;
use App\Services\Execution\ExecutionEngine;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

class BroadcastChannelTest extends AutomationTestCase
{
    private User $user;

    private Organization $organization;

    private WorkflowExecution $execution;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'broadcasting.default' => 'reverb',
            'broadcasting.connections.reverb.key' => 'key',
            'broadcasting.connections.reverb.secret' => 'secret',
            'broadcasting.connections.reverb.app_id' => 'app',
            'broadcasting.connections.reverb.options.host' => 'localhost',
        ]);

        // They were registered for the broadcaster of phpunit.xml.
        require base_path('routes/channels.php');

        [$this->user, $this->organization, $this->execution] = $this->startedRun();
    }

    private function startedRun(): array
    {
        [$user, $organization, $workflow] = $this->publishedWorkflow();

        $execution = app(ExecutionEngine::class)
            ->start($workflow, $user, [], (string) Str::uuid())['execution'];

        return [$user, $organization, $execution];
    }

    private function join(string $channel, ?Organization $active = null): TestResponse
    {
        return $this->actingAs($this->user, 'api')->postJson(
            '/api/v1/broadcasting/auth',
            ['socket_id' => '1.1', 'channel_name' => "private-{$channel}"],
            ['X-Organization-Id' => ($active ?? $this->organization)->id]
        );
    }

    private function monitoring(Organization $organization): string
    {
        return "organizations.{$organization->id}.monitoring";
    }

    private function execution(Organization $organization, string $id): string
    {
        return "organizations.{$organization->id}.executions.{$id}";
    }

    public function test_members_can_join_the_channels_the_event_uses(): void
    {
        $channels = (new ExecutionChanged(
            $this->organization->id,
            $this->execution->id
        ))->broadcastOn();

        $this->assertCount(2, $channels);

        foreach ($channels as $channel) {
            $this->join(Str::after($channel->name, 'private-'))
                ->assertOk()
                ->assertJsonPath('auth', 'key:'.hash_hmac(
                    'sha256',
                    "1.1:{$channel->name}",
                    'secret'
                ));
        }
    }

    public function test_other_organizations_stay_private(): void
    {
        [, $other, $execution] = $this->startedRun();

        // As a member of only the first organization.
        $this->join($this->monitoring($other))->assertForbidden();
        $this->join($this->execution($other, $execution->id))->assertForbidden();
        $this->join($this->monitoring($other), $other)->assertForbidden();

        // Someone else's run, under the own organization.
        $this->join($this->execution($this->organization, $execution->id))
            ->assertForbidden();
    }

    public function test_the_channel_must_belong_to_the_active_organization(): void
    {
        [, $second] = $this->startedRun();
        $second->memberships()->create([
            'user_id' => $this->user->id,
            'role_id' => Role::where('slug', 'viewer')->value('id'),
            'status' => 'active',
        ]);

        $this->join($this->monitoring($second))->assertForbidden();
        $this->join($this->monitoring($second), $second)->assertOk();
    }

    public function test_it_needs_the_permission_to_view_workflows(): void
    {
        $role = Role::create(['slug' => 'billing-only', 'name' => 'Billing']);
        $this->user->memberships()->update(['role_id' => $role->id]);

        $this->join($this->monitoring($this->organization))->assertForbidden();
        $this->join($this->execution($this->organization, $this->execution->id))
            ->assertForbidden();
    }

    public function test_unknown_or_invalid_ids_are_refused(): void
    {
        $this->join($this->execution($this->organization, (string) Str::uuid()))
            ->assertForbidden();
        $this->join($this->execution($this->organization, 'not-an-id'))
            ->assertForbidden();
        $this->join('organizations.not-an-id.monitoring')->assertForbidden();
        $this->join('something-else')->assertForbidden();
    }

    public function test_it_needs_a_login(): void
    {
        $this->postJson('/api/v1/broadcasting/auth', [
            'socket_id' => '1.1',
            'channel_name' => 'private-'.$this->monitoring($this->organization),
        ])->assertUnauthorized();
    }
}
