<?php

namespace App\Console\Commands;

use App\Models\WorkflowTrigger;
use App\Services\Automation\Triggers\TriggerManager;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

class DispatchScheduledWorkflows extends Command
{
    protected $signature = 'workflow:dispatch-scheduled';

    protected $description =
        'Start due scheduled workflow executions';

    public function handle(
        TriggerManager $manager
    ): int {
        $triggerIds = WorkflowTrigger::query()
            ->where('enabled', true)
            ->where('kind', 'schedule')
            ->where('next_run_at', '<=', now())
            ->orderBy('next_run_at')
            ->limit(100)
            ->pluck('id');

        $started = 0;

        foreach ($triggerIds as $id) {

            try {

                if ($manager->runDue($id)) {
                    $started++;
                }

            } catch (Throwable $exception) {

                Log::warning(
                    'Scheduled workflow dispatch failed.',
                    [
                        'trigger_id' => $id,
                        'exception_type' =>
                            get_class($exception),
                    ]
                );
            }
        }

        $this->info(
            "Dispatched {$started} scheduled workflow(s)."
        );

        return self::SUCCESS;
    }
}
