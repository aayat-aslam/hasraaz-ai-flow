<?php

namespace App\Services\Monitoring;

use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Laravel\Horizon\Contracts\MasterSupervisorRepository;
use Throwable;

/**
 * Whether the platform itself works. Each check stands alone, so one that
 * can't be made doesn't hide the others.
 */
class OperationalMetrics
{
    /** Written every minute by the scheduler. */
    public const HEARTBEAT = 'monitoring:scheduler-heartbeat';

    private const HEARTBEAT_SECONDS = 150;

    // Work is handed out every five seconds, so this long means it is stuck.
    private const OVERDUE_SECONDS = 60;

    public function __construct(
        private readonly MasterSupervisorRepository $masters
    ) {}

    /**
     * Each check has a status (ok, warning or critical), a message and numbers.
     */
    public function checks(): array
    {
        $checks = [
            'database' => $this->check($this->database(...)),
            'scheduler' => $this->check($this->scheduler(...)),
            'horizon' => $this->check($this->horizon(...)),
        ];

        foreach (config('horizon.defaults') as $supervisor) {
            foreach ($supervisor['queue'] as $queue) {
                $checks["queue:{$queue}"] = $this->check(
                    fn () => $this->queue($supervisor['connection'], $queue)
                );
            }
        }

        return $checks + [
            'workflow_nodes' => $this->check($this->workflowNodes(...)),
            'live_updates' => $this->check($this->liveUpdates(...)),
            'failed_jobs' => $this->check($this->failedJobs(...)),
            'billing' => $this->check($this->billing(...)),
        ];
    }

    private function check(Closure $check): array
    {
        try {
            return $check();
        } catch (Throwable $exception) {
            // The message can contain a host or password.
            return $this->result(
                'critical',
                'Could not be checked ('.class_basename($exception).').'
            );
        }
    }

    private function database(): array
    {
        $start = hrtime(true);
        DB::select('select 1');
        $ms = round((hrtime(true) - $start) / 1e6, 1);

        return $this->result('ok', "Answers in {$ms} ms.", ['milliseconds' => $ms]);
    }

    private function scheduler(): array
    {
        $last = Cache::get(self::HEARTBEAT);

        if (! $last) {
            return $this->result('critical', 'Not running.', ['seconds_ago' => null]);
        }

        $age = max(0, now()->timestamp - (int) $last);

        return $this->result(
            $age > self::HEARTBEAT_SECONDS ? 'critical' : 'ok',
            "Last seen {$age} seconds ago.",
            ['seconds_ago' => $age]
        );
    }

    private function horizon(): array
    {
        $masters = collect($this->masters->all());

        if ($masters->isEmpty()) {
            return $this->result('critical', 'Not running.');
        }

        return $masters->contains('status', 'paused')
            ? $this->result('warning', 'Paused.')
            : $this->result('ok', 'Running.');
    }

    private function queue(string $connection, string $name): array
    {
        $queue = Queue::connection($connection);
        $waiting = $queue->pendingSize($name);
        $oldest = $queue->creationTimeOfOldestPendingJob($name);
        $age = $oldest ? max(0, now()->timestamp - (int) $oldest) : 0;

        return $this->result(
            $age > config("horizon.waits.{$connection}:{$name}", 60)
                ? 'warning'
                : 'ok',
            $waiting
                ? "{$waiting} waiting, the oldest for {$age} seconds."
                : 'Nothing waiting.',
            ['waiting' => $waiting, 'oldest_seconds' => $age]
        );
    }

    /** Nodes that could run, but that nobody has started. */
    private function workflowNodes(): array
    {
        $overdue = DB::table('node_executions')
            ->join('workflow_executions', 'workflow_executions.id', '=', 'execution_id')
            ->whereIn('workflow_executions.status', ['queued', 'running'])
            ->whereIn('node_executions.status', ['ready', 'retry_wait'])
            ->where('available_at', '<=', now()->subSeconds(self::OVERDUE_SECONDS))
            ->count();

        return $this->result(
            $overdue ? 'warning' : 'ok',
            $overdue ? "{$overdue} waiting for too long." : 'None waiting for too long.',
            ['overdue' => $overdue]
        );
    }

    private function liveUpdates(): array
    {
        $overdue = DB::table('execution_event_deliveries')
            ->where('status', 'pending')
            ->where('available_at', '<=', now()->subSeconds(self::OVERDUE_SECONDS))
            ->count();

        // Resolved by the next message that arrives.
        $failing = DB::table('monitoring_incidents')
            ->where('type', 'broadcast_failed')
            ->where('status', 'open')
            ->exists();

        return $this->result(
            $overdue || $failing ? 'warning' : 'ok',
            match (true) {
                $failing => 'The last message could not be sent.',
                $overdue > 0 => "{$overdue} waiting for too long.",
                default => 'All sent.',
            },
            ['overdue' => $overdue]
        );
    }

    private function failedJobs(): array
    {
        $recent = DB::table('failed_jobs')
            ->where('failed_at', '>=', now()->subHour())
            ->count();

        return $this->result(
            $recent ? 'warning' : 'ok',
            "{$recent} in the last hour.",
            ['last_hour' => $recent]
        );
    }

    /** Payments that need someone to look at them. */
    private function billing(): array
    {
        $subscriptions = fn () => DB::table('billing_subscriptions');

        $numbers = [
            'queue_depth' => Queue::connection('redis')->size('billing'),

            'open_subscriptions' => $subscriptions()
                ->where('is_open', true)
                ->count(),

            'unknown_checkouts' => $subscriptions()
                ->where('status', 'unknown')
                ->count(),

            'unknown_cancellations' => $subscriptions()
                ->where('cancel_state', 'unknown')
                ->count(),

            // Paid, but without access until it is verified again.
            'stale_verifications' => $subscriptions()
                ->where('status', 'active')
                ->where(
                    'last_verified_at',
                    '<',
                    now()->subMinutes(config('billing.reverify_minutes'))
                )
                ->count(),

            'unknown_ai_reservations' => DB::table('billing_ai_reservations')
                ->where('status', 'unknown')
                ->count(),
        ];

        $problems = array_filter([
            'checkouts not confirmed' => $numbers['unknown_checkouts'],
            'cancellations not confirmed' => $numbers['unknown_cancellations'],
            'paid plans not verified in time' => $numbers['stale_verifications'],
        ]);

        return $this->result(
            $problems ? 'warning' : 'ok',
            $problems
                ? collect($problems)
                    ->map(fn (int $count, string $what) => "{$count} {$what}")
                    ->implode(', ').'.'
                : "{$numbers['open_subscriptions']} open subscriptions, all confirmed.",
            $numbers
        );
    }

    private function result(string $status, string $message, array $numbers = []): array
    {
        return ['status' => $status, 'message' => $message] + $numbers;
    }
}
