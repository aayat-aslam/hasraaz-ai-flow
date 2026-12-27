<?php

namespace App\Console\Commands;

use App\Jobs\RunWorkflowNode;
use App\Models\NodeExecution;
use Illuminate\Console\Command;

class DispatchWorkflowNodes extends Command
{
    protected $signature = 'workflow:dispatch';

    protected $description =
        'Dispatch ready, retryable and expired workflow nodes';

    public function handle(): int
    {
        $nodeIds = NodeExecution::query()

            ->whereHas(
                'execution',
                fn ($query) =>
                $query->whereIn(
                    'status',
                    ['queued', 'running']
                )
            )

            ->where(function ($query) {
                $query

                    ->where('status', 'ready')

                    ->orWhere(function ($retry) {
                        $retry
                            ->where('status', 'retry_wait')
                            ->where('available_at', '<=', now());
                    })

                    ->orWhere(function ($expired) {
                        $expired
                            ->where('status', 'running')
                            ->where('lease_expires_at', '<=', now());
                    });
            })

            ->orderBy('updated_at')

            ->limit(200)

            ->pluck('id');

        foreach ($nodeIds as $nodeId) {
            RunWorkflowNode::dispatch($nodeId);
        }

        return self::SUCCESS;
    }
}
