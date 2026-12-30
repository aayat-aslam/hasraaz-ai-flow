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

    // A few unusable answers are normal, and say little when there are few.
    private const REJECTED_GRAPHS_PERCENT = 25;

    private const REJECTED_GRAPHS_MINIMUM = 10;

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
            'assistant' => $this->check($this->assistant(...)),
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

        return $this->problems(
            $problems,
            "{$numbers['open_subscriptions']} open subscriptions, all confirmed.",
            $numbers
        );
    }

    /** What the AI assistant was asked for. */
    private function assistant(): array
    {
        $generations = fn (string ...$status) => DB::table('assistant_generations')
            ->whereIn('status', $status);

        $today = now()->utc()->startOfDay();

        $numbers = [
            'queue_depth' => Queue::connection('redis')->size('assistant'),

            'queued_generations' => $generations('queued')->count(),

            // The queue itself can be empty when nothing is handed out.
            'overdue_generations' => $generations('queued')
                ->where('available_at', '<=', now()->subSeconds(self::OVERDUE_SECONDS))
                ->count(),

            'running_generations' => $generations('running')->count(),

            'expired_leases' => $generations('running')
                ->where('lease_expires_at', '<=', now())
                ->count(),

            'unknown_generations' => $generations('unknown')->count(),

            // They stay unknown, so older ones must not warn forever.
            'unknown_last_day' => $generations('unknown')
                ->where('finished_at', '>=', now()->subDay())
                ->count(),

            'rejected_graphs_today' => $generations('rejected')
                ->where('created_at', '>=', $today)
                ->count(),

            'answers_today' => $generations('completed', 'rejected')
                ->where('created_at', '>=', $today)
                ->count(),
        ];

        $rejectsTooMany = $numbers['answers_today'] >= self::REJECTED_GRAPHS_MINIMUM
            && $numbers['rejected_graphs_today'] * 100
                > $numbers['answers_today'] * self::REJECTED_GRAPHS_PERCENT;

        return $this->problems(
            array_filter([
                'waiting for too long' => $numbers['overdue_generations'],
                'stopped halfway' => $numbers['expired_leases'],
                'with an unknown outcome in the last day' => $numbers['unknown_last_day'],
                "of {$numbers['answers_today']} answers unusable today" => $rejectsTooMany
                    ? $numbers['rejected_graphs_today']
                    : 0,
            ]),
            "{$numbers['queued_generations']} waiting, {$numbers['running_generations']} running.",
            $numbers
        );
    }

    /** A warning that lists how many of each problem there are, if any. */
    private function problems(array $problems, string $otherwise, array $numbers): array
    {
        return $this->result(
            $problems ? 'warning' : 'ok',
            $problems
                ? collect($problems)
                    ->map(fn (int $count, string $what) => "{$count} {$what}")
                    ->implode(', ').'.'
                : $otherwise,
            $numbers
        );
    }

    private function result(string $status, string $message, array $numbers = []): array
    {
        return ['status' => $status, 'message' => $message] + $numbers;
    }
}
