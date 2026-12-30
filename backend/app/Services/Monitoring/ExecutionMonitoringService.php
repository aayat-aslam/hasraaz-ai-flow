<?php

namespace App\Services\Monitoring;

use App\Models\NodeExecution;
use App\Models\WorkflowExecution;
use App\Services\Workflow\NodeName;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The live view of one execution. Node input and output are left out, and can
 * be loaded for one node at a time from /executions/{id}/nodes/{node}.
 */
class ExecutionMonitoringService
{
    public function snapshot(WorkflowExecution $execution): array
    {
        // Read before the rest. A change in between then comes twice, in the
        // snapshot and as an event, instead of never.
        $lastEventId = (int) DB::table('execution_events')
            ->where('execution_id', $execution->id)
            ->max('id');

        $execution->refresh();

        $nodes = $execution->nodes()
            ->get([
                'id', 'node_key', 'node_type', 'status', 'attempts',
                'max_attempts', 'branch', 'error_message', 'available_at',
                'started_at', 'finished_at',
            ])
            ->keyBy('node_key');

        $list = $this->inOrder($execution->publishedVersion->definition)
            ->filter(fn (array $node) => $nodes->has($node['id']))
            ->map(fn (array $node) => [
                'name' => NodeName::for($node),
                ...$nodes[$node['id']]->toArray(),
            ])
            ->values();

        return [
            'id' => $execution->id,
            'workflow_id' => $execution->workflow_id,
            'workflow_name' => $execution->workflow->name,
            'version_number' => $execution->version_number,
            'trigger_type' => $execution->trigger_type,
            'status' => $execution->status,
            'error_message' => $execution->error_message,
            'created_at' => $execution->created_at,
            'started_at' => $execution->started_at,
            'finished_at' => $execution->finished_at,
            'progress' => [
                'total' => $nodes->count(),
                'finished' => $nodes->reject(fn (NodeExecution $node) => in_array(
                    $node->status,
                    NodeExecution::ACTIVE,
                    true
                ))->count(),
            ],
            'nodes' => $list,
            'last_event_id' => $lastEventId,
        ];
    }

    /**
     * Each node after the ones it waits for. The definition has them in the
     * order they were added, with those of sub-workflows at the end.
     */
    private function inOrder(array $definition): Collection
    {
        $waiting = collect($definition['nodes'])->keyBy('id');
        $sources = collect($definition['edges'])
            ->groupBy('target')
            ->map(fn (Collection $edges) => $edges->pluck('source'));
        $ordered = collect();

        while ($waiting->isNotEmpty()) {
            $next = $waiting->first(
                fn (array $node, string $id) => ! $sources->get($id, collect())
                    ->contains(fn (string $source) => $waiting->has($source))
            ) ?? $waiting->first();

            $ordered->push($next);
            $waiting->forget($next['id']);
        }

        return $ordered;
    }

    /** What happened after the event $after, the oldest first. */
    public function events(
        WorkflowExecution $execution,
        int $after,
        int $limit
    ): array {
        $rows = DB::table('execution_events')
            ->where('execution_id', $execution->id)
            ->where('id', '>', $after)
            ->orderBy('id')
            ->limit($limit + 1)
            ->get();

        $events = $rows->take($limit);

        return [
            'data' => $events->map(fn (object $event) => [
                'id' => $event->id,
                'type' => $event->event_type,
                'node_execution_id' => $event->node_execution_id,
                'node_key' => $event->node_key,
                'from_status' => $event->from_status,
                'to_status' => $event->to_status,
                'attempt' => $event->attempt,
                'error_message' => $event->error_message,
                'occurred_at' => Carbon::parse($event->occurred_at),
            ])->values(),
            'last_event_id' => $events->last()?->id ?? $after,
            'has_more' => $rows->count() > $limit,
        ];
    }
}
