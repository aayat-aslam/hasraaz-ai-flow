<?php

namespace Tests\Feature;

use App\Contracts\Execution\NodeRunnerInterface;
use App\Exceptions\Execution\RetryableNodeException;
use App\Models\WorkflowExecution;
use App\Services\Execution\ExecutionEngine;
use App\Services\Execution\NodeRegistry;
use App\Services\Execution\NodeResult;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use RuntimeException;

class ExecutionMonitoringTest extends AutomationTestCase
{
    private function start(array $input = []): WorkflowExecution
    {
        [$user, , $workflow] = $this->publishedWorkflow();

        return app(ExecutionEngine::class)->start(
            $workflow,
            $user,
            $input,
            (string) Str::uuid()
        )['execution']->fresh();
    }

    private function events(WorkflowExecution $execution): Collection
    {
        return DB::table('execution_events')
            ->where('execution_id', $execution->id)
            ->orderBy('id')
            ->get();
    }

    /** Such as "trigger: ready > running", or "execution: queued". */
    private function history(WorkflowExecution $execution): array
    {
        return $this->events($execution)->map(
            fn ($event) => ($event->node_key ?? 'execution').': '.
                ($event->from_status ? $event->from_status.' > ' : '').
                $event->to_status
        )->all();
    }

    public function test_a_run_leaves_its_whole_history(): void
    {
        $execution = $this->start(['secret' => 'private-value']);

        $this->assertSame([
            'execution: queued',
            'trigger: pending > ready',
            'trigger: ready > running',
            'execution: queued > running',
            'trigger: running > succeeded',
            'output: pending > ready',
            'output: ready > running',
            'output: running > succeeded',
            'execution: running > succeeded',
        ], $this->history($execution));

        $events = $this->events($execution);
        $this->assertSame('execution.queued', $events[0]->event_type);
        $this->assertSame('node.running', $events[2]->event_type);
        $this->assertSame(1, (int) $events[2]->attempt);
        $this->assertSame(
            [$execution->organization_id],
            $events->pluck('organization_id')->unique()->all()
        );
        $this->assertEqualsWithDelta(
            time(),
            strtotime($events[0]->occurred_at.(DB::getDriverName() === 'sqlite' ? ' UTC' : '')),
            60
        );
        $this->assertStringNotContainsString('private-value', $events->toJson());
    }

    public function test_every_event_waits_to_be_delivered_once(): void
    {
        $execution = $this->start();

        $deliveries = DB::table('execution_event_deliveries')->orderBy('event_id')->get();

        $this->assertEquals(
            $this->events($execution)->pluck('id'),
            $deliveries->pluck('event_id')
        );
        $this->assertSame(['pending'], $deliveries->pluck('status')->unique()->all());
        $this->assertSame(
            $deliveries->count(),
            DB::table('execution_event_deliveries')
                ->where('available_at', '<=', now()->addSecond())->count()
        );
    }

    public function test_cancelling_records_nodes_that_are_updated_in_bulk(): void
    {
        Queue::fake();
        $execution = $this->start();
        app(ExecutionEngine::class)->cancel($execution);

        $history = $this->history($execution);

        $this->assertSame('execution: queued > cancelled', $history[2]);
        $this->assertEqualsCanonicalizing(
            ['trigger: ready > cancelled', 'output: pending > cancelled'],
            array_slice($history, 3)
        );
    }

    public function test_retries_keep_the_error_of_each_attempt(): void
    {
        app(NodeRegistry::class)->register('trigger', new class implements NodeRunnerInterface
        {
            private int $runs = 0;

            public function execute(array $node, mixed $input, string $idempotencyKey): NodeResult
            {
                if (++$this->runs === 1) {
                    throw new RetryableNodeException('Try again.');
                }

                return new NodeResult($input);
            }

            public function safeToRepeat(): bool
            {
                return true;
            }
        });

        $execution = $this->start();
        $this->travel(10)->seconds();
        app(ExecutionEngine::class)->executeNode(
            $execution->nodes()->where('node_key', 'trigger')->value('id')
        );

        $this->assertSame(
            [
                ['ready', 0, null],
                ['running', 1, null],
                ['retry_wait', 1, 'Try again.'],
                ['running', 2, null],
                ['succeeded', 2, null],
            ],
            $this->events($execution)->where('node_key', 'trigger')
                ->map(fn ($event) => [
                    $event->to_status, (int) $event->attempt, $event->error_message,
                ])->values()->all()
        );
    }

    public function test_only_status_changes_that_are_saved_are_recorded(): void
    {
        $execution = $this->start();
        $before = $this->history($execution);

        $execution->update(['status' => 'succeeded', 'error_message' => 'Note']);

        try {
            DB::transaction(function () use ($execution) {
                $execution->update(['status' => 'failed']);
                throw new RuntimeException;
            });
        } catch (RuntimeException) {
        }

        $this->assertSame($before, $this->history($execution));
    }

    public function test_deleting_a_run_deletes_its_history(): void
    {
        $this->start()->delete();

        $this->assertDatabaseCount('execution_events', 0);
        $this->assertDatabaseCount('execution_event_deliveries', 0);
    }

    public function test_the_migrations_can_be_undone(): void
    {
        $path = fn (string $name) => database_path("migrations/2026_12_28_{$name}.php");
        $tables = require $path('150000_create_monitoring_tables');
        $triggers = require $path('150001_install_execution_monitoring_triggers');

        $triggers->down();
        $this->assertSame([], $this->history($this->start()));

        $tables->down();
        $this->assertFalse(Schema::hasTable('execution_events'));
        $this->start();

        $tables->up();
        $triggers->up();
        $this->assertCount(9, $this->history($this->start()));
    }
}
