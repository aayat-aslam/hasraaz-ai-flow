<?php

namespace App\Console\Commands;

use App\Jobs\RunWorkflowNode;
use App\Models\NodeExecution;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;

class DispatchWorkflowNodes extends Command
{
    protected $signature = 'workflow:dispatch';

    protected $description =
        'Dispatch ready, retryable and expired workflow nodes';

    public function handle(): int
    {
        // Separate limits, so a long line of ready nodes cannot hold
        // back retries and recovery.
        $nodeIds = $this->nodes('retry_wait', 'available_at')
            ->merge($this->nodes('running', 'lease_expires_at'))
            ->merge($this->nodes('ready', 'available_at'));

        foreach ($nodeIds as $nodeId) {
            RunWorkflowNode::dispatch($nodeId);
        }

        return self::SUCCESS;
    }

    private function nodes(
        string $status,
        string $dueColumn
    ): Collection {
        return NodeExecution::query()
            ->whereHas(
                'execution',
                fn ($query) => $query->whereIn(
                    'status',
                    ['queued', 'running']
                )
            )
            ->where('status', $status)
            ->where($dueColumn, '<=', now())
            ->orderBy($dueColumn)
            ->limit(200)
            ->pluck('id');
    }
}
