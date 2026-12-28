<?php

namespace App\Console\Commands;

use App\Services\Monitoring\OperationalMetrics;
use Illuminate\Console\Command;

class MonitoringHealth extends Command
{
    protected $signature = 'monitoring:health
        {--json : Print JSON, for a monitoring tool}';

    protected $description =
        'Check the scheduler, Horizon, queues and database. Fails when one is critical';

    public function handle(OperationalMetrics $metrics): int
    {
        $checks = $metrics->checks();
        $statuses = array_column($checks, 'status');

        $status = match (true) {
            in_array('critical', $statuses, true) => 'critical',
            in_array('warning', $statuses, true) => 'warning',
            default => 'ok',
        };

        if ($this->option('json')) {
            $this->line(json_encode([
                'status' => $status,
                'checked_at' => now()->toIso8601String(),
                'checks' => $checks,
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        } else {
            $colours = ['ok' => 'green', 'warning' => 'yellow', 'critical' => 'red'];

            foreach ($checks as $name => $check) {
                $this->components->twoColumnDetail(
                    "{$name}  <fg=gray>{$check['message']}</>",
                    "<fg={$colours[$check['status']]};options=bold>{$check['status']}</>"
                );
            }
        }

        return $status === 'critical' ? self::FAILURE : self::SUCCESS;
    }
}
