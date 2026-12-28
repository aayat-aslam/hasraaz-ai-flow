<?php

namespace Tests\Feature;

use App\Events\ExecutionChanged;
use App\Jobs\PublishExecutionEvent;
use App\Models\Organization;
use App\Models\Role;
use App\Models\User;
use App\Models\Workflow;
use App\Models\WorkflowExecution;
use App\Services\Execution\ExecutionEngine;
use App\Services\Monitoring\ExecutionEventPublisher;
use App\Services\Monitoring\ExecutionEventRelay;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use RuntimeException;

class MonitoringTest extends AutomationTestCase
{
    private User $user;

    private Organization $organization;

    private Workflow $workflow;

    protected function setUp(): void
    {
        parent::setUp();

        // Nothing may reach a WebSocket server.
        Event::fake([ExecutionChanged::class]);

        // Late enough on a fixed day that nothing crosses midnight.
        $this->travelTo(now()->setTime(12, 0));

        [$this->user, $this->organization, $this->workflow] = $this->publishedWorkflow();
    }

    private function start(?Workflow $workflow = null, ?User $user = null): WorkflowExecution
    {
        $execution = app(ExecutionEngine::class)->start(
            $workflow ?? $this->workflow,
            $user ?? $this->user,
            ['secret' => 'private-value'],
            (string) Str::uuid()
        )['execution']->fresh();

        // The triggers use the clock of the database.
        DB::table('execution_events')->update(['occurred_at' => now()]);
        DB::table('execution_event_deliveries')->where('attempts', 0)
            ->update(['available_at' => now()]);

        return $execution;
    }

    private function failedRun(string $message): WorkflowExecution
    {
        Queue::fake();
        $execution = $this->start();
        $execution->update([
            'status' => 'failed', 'error_message' => $message,
            'started_at' => now(), 'finished_at' => now(),
        ]);
        DB::table('execution_events')->update(['occurred_at' => now()]);
        DB::table('execution_event_deliveries')->where('attempts', 0)
            ->update(['available_at' => now()]);

        return $execution;
    }

    private function statuses(): array
    {
        return DB::table('execution_event_deliveries')
            ->distinct()->orderBy('status')->pluck('status')->all();
    }

    private function publisherFails(): void
    {
        $this->mock(ExecutionEventPublisher::class)
            ->shouldReceive('publish')
            ->andThrow(new RuntimeException('https://host?auth_signature=secret'));
    }

    private function api(string $path): TestResponse
    {
        return $this->actingAs($this->user, 'api')->getJson(
            "/api/v1/{$path}",
            ['X-Organization-Id' => $this->organization->id]
        );
    }

    public function test_waiting_events_of_a_run_are_sent_as_one_message(): void
    {
        $execution = $this->start();

        $this->artisan('monitoring:dispatch-events')->assertSuccessful();
        $this->artisan('monitoring:dispatch-events')->assertSuccessful();

        Event::assertDispatchedTimes(ExecutionChanged::class, 1);
        Event::assertDispatched(
            ExecutionChanged::class,
            fn (ExecutionChanged $event) => $event->broadcastOn()[0]->name ===
                "private-organizations.{$this->organization->id}.executions.{$execution->id}"
        );
        $this->assertSame(['delivered'], $this->statuses());
    }

    public function test_each_run_gets_its_own_job(): void
    {
        $first = $this->start();
        $second = $this->start();
        Queue::fake();

        $this->artisan('monitoring:dispatch-events');

        $this->assertSame(
            [$first->id, $second->id],
            Queue::pushed(PublishExecutionEvent::class)->pluck('executionId')->all()
        );
    }

    public function test_a_failed_message_is_tried_again_later(): void
    {
        $execution = $this->start();
        $this->publisherFails();
        $relay = app(ExecutionEventRelay::class);

        $relay->deliver($execution->id);

        $this->assertSame(['pending'], $this->statuses());
        $this->assertCount(0, $relay->waitingExecutions());
        $this->assertDatabaseHas('execution_event_deliveries', [
            'attempts' => 1, 'last_error' => 'RuntimeException', 'lease_token' => null,
        ]);
        $this->assertDatabaseHas('monitoring_incidents', [
            'type' => 'broadcast_failed', 'status' => 'open', 'organization_id' => null,
        ]);

        $this->travel(6)->seconds();
        $this->assertCount(1, $relay->waitingExecutions());

        $this->app->forgetInstance(ExecutionEventPublisher::class);
        app(ExecutionEventRelay::class)->deliver($execution->id);

        $this->assertSame(['delivered'], $this->statuses());
        $this->assertDatabaseHas('monitoring_incidents', [
            'type' => 'broadcast_failed', 'status' => 'resolved',
        ]);
    }

    public function test_it_gives_up_after_the_last_attempt(): void
    {
        $execution = $this->start();
        $this->publisherFails();

        for ($i = 0; $i < ExecutionEventRelay::MAX_ATTEMPTS; $i++) {
            $this->assertSame(['pending'], $this->statuses());
            app(ExecutionEventRelay::class)->deliver($execution->id);
            $this->travel(301)->seconds();
        }

        $this->assertSame(['failed'], $this->statuses());
        $this->assertDatabaseHas('monitoring_incidents', [
            'type' => 'broadcast_failed', 'occurrences' => ExecutionEventRelay::MAX_ATTEMPTS,
        ]);
    }

    public function test_events_of_a_stopped_worker_are_sent_again(): void
    {
        $this->start();
        DB::table('execution_event_deliveries')->update([
            'status' => 'sending', 'attempts' => 1,
            'lease_token' => (string) Str::uuid(),
            'lease_expires_at' => now()->addMinute(),
        ]);

        $this->artisan('monitoring:dispatch-events');
        $this->assertSame(['sending'], $this->statuses());

        $this->travel(61)->seconds();
        $this->artisan('monitoring:dispatch-events');
        $this->assertSame(['delivered'], $this->statuses());
    }

    public function test_failed_runs_of_a_workflow_share_an_incident(): void
    {
        $this->failedRun('First');
        $last = $this->failedRun('Second');
        $this->publisherFails();
        $relay = app(ExecutionEventRelay::class);
        $incident = fn () => DB::table('monitoring_incidents')
            ->where('type', 'execution_failed')->sole();

        // Sending again must not count the failures again.
        foreach ([1, 2] as $attempt) {
            $relay->waitingExecutions()->each($relay->deliver(...));
            $this->travel(10)->seconds();
        }

        $this->assertSame(2, (int) $incident()->occurrences);
        $this->assertSame('Second', $incident()->message);
        $this->assertSame($last->id, $incident()->last_execution_id);
        $this->assertSame('open', $incident()->status);

        // It works again.
        Queue::fake();
        $this->start()->update(['status' => 'succeeded']);
        DB::table('execution_events')->update(['occurred_at' => now()]);
        DB::table('execution_event_deliveries')->update(['available_at' => now()]);
        $relay->waitingExecutions()->each($relay->deliver(...));

        $this->assertSame('resolved', $incident()->status);
    }

    public function test_the_monitor_shows_progress_without_node_data(): void
    {
        $execution = $this->start();

        $response = $this->api("executions/{$execution->id}/monitor")
            ->assertOk()
            ->assertJsonPath('data.status', 'succeeded')
            ->assertJsonPath('data.workflow_name', 'Automation workflow')
            ->assertJsonPath('data.progress', ['total' => 2, 'finished' => 2])
            ->assertJsonPath('data.nodes.0.name', 'Trigger')
            ->assertJsonPath('data.nodes.1.status', 'succeeded')
            ->assertJsonPath('data.last_event_id', DB::table('execution_events')->max('id'));

        $this->assertStringNotContainsString('private-value', $response->content());
        $this->assertStringNotContainsString('lease', $response->content());
    }

    public function test_the_list_of_runs_names_their_workflow(): void
    {
        $this->start();
        // Archived workflows keep their name.
        $this->workflow->delete();

        $this->api('executions')
            ->assertOk()
            ->assertJsonPath('data.0.workflow_name', 'Automation workflow');
    }

    public function test_events_can_be_read_in_parts(): void
    {
        $path = "executions/{$this->start()->id}/events";

        $first = $this->api("{$path}?limit=5")
            ->assertOk()
            ->assertJsonCount(5, 'data')
            ->assertJsonPath('data.0.type', 'execution.queued')
            ->assertJsonPath('has_more', true);
        $last = $first->json('last_event_id');

        $second = $this->api("{$path}?limit=5&after={$last}")
            ->assertJsonCount(4, 'data')
            ->assertJsonPath('data.3.type', 'execution.succeeded')
            ->assertJsonPath('has_more', false);
        $last = $second->json('last_event_id');

        $this->api("{$path}?after={$last}")
            ->assertJsonCount(0, 'data')
            ->assertJsonPath('last_event_id', $last);

        $this->api("{$path}?after=-1")->assertUnprocessable();
        $this->api("{$path}?limit=201")->assertUnprocessable();
    }

    public function test_the_dashboard_adds_up_the_runs_of_the_period(): void
    {
        $this->start()->update([
            'started_at' => now(), 'finished_at' => now()->addSeconds(4),
        ]);
        $this->start()->update([
            'started_at' => now(), 'finished_at' => now()->addSeconds(7),
        ]);
        $this->start()->forceFill(['created_at' => now()->subDays(3)])->save();

        // Another organization, which must not be counted.
        [$other, , $workflow] = $this->publishedWorkflow();
        $this->start($workflow, $other);

        $this->failedRun('Broken');
        $relay = app(ExecutionEventRelay::class);
        $relay->waitingExecutions()->each($relay->deliver(...));
        $this->start();

        $this->api('monitoring/dashboard?days=2')
            ->assertOk()
            ->assertJsonPath('data.summary', [
                'total' => 4, 'succeeded' => 2, 'failed' => 1, 'cancelled' => 0,
                'success_rate' => 66.7, 'average_seconds' => 5.5,
            ])
            ->assertJsonPath('data.active', ['queued' => 1, 'running' => 0])
            ->assertJsonPath('data.daily', [
                ['date' => now()->subDay()->toDateString(), 'total' => 0, 'succeeded' => 0, 'failed' => 0, 'cancelled' => 0],
                ['date' => now()->toDateString(), 'total' => 4, 'succeeded' => 2, 'failed' => 1, 'cancelled' => 0],
            ])
            ->assertJsonPath('data.failing_workflows', [[
                'workflow_id' => $this->workflow->id,
                'workflow_name' => 'Automation workflow',
                'failed' => 1,
            ]])
            ->assertJsonPath('data.incidents.open', 1)
            ->assertJsonPath('data.incidents.latest.0.message', 'Broken');

        $this->api('monitoring/dashboard')
            ->assertJsonPath('data.summary.total', 5)
            ->assertJsonCount(7, 'data.daily');
        $this->api('monitoring/dashboard?days=91')->assertUnprocessable();
    }

    public function test_an_empty_dashboard_has_no_rates(): void
    {
        $this->api('monitoring/dashboard')
            ->assertOk()
            ->assertJsonPath('data.summary.total', 0)
            ->assertJsonPath('data.summary.success_rate', null)
            ->assertJsonPath('data.summary.average_seconds', null)
            ->assertJsonPath('data.incidents', ['open' => 0, 'latest' => []]);
    }

    public function test_monitoring_is_private(): void
    {
        [$other, , $workflow] = $this->publishedWorkflow();
        $foreign = $this->start($workflow, $other);
        $own = $this->start();

        $this->api("executions/{$foreign->id}/monitor")->assertNotFound();
        $this->api("executions/{$foreign->id}/events")->assertNotFound();
        $this->api('executions/not-an-id/monitor')->assertNotFound();

        $role = Role::create(['slug' => 'billing-only', 'name' => 'Billing']);
        $this->user->memberships()->update(['role_id' => $role->id]);

        $this->api("executions/{$own->id}/monitor")->assertForbidden();
        $this->api("executions/{$own->id}/events")->assertForbidden();
        $this->api('monitoring/dashboard')->assertForbidden();
    }
}
