<?php

namespace App\Console\Commands;

use App\Jobs\PublishExecutionEvent;
use App\Services\Monitoring\ExecutionEventRelay;
use Illuminate\Console\Command;

class DispatchExecutionEvents extends Command
{
    protected $signature = 'monitoring:dispatch-events';

    protected $description =
        'Send waiting execution events to the WebSocket server';

    public function handle(ExecutionEventRelay $relay): int
    {
        foreach ($relay->waitingExecutions() as $executionId) {
            PublishExecutionEvent::dispatch($executionId);
        }

        return self::SUCCESS;
    }
}
