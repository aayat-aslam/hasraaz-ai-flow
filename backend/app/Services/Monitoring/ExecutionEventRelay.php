<?php

namespace App\Services\Monitoring;

use App\Models\WorkflowExecution;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Sends waiting events to the WebSocket server. The message only says that an
 * execution changed, so all waiting events of one execution share a message.
 * It can arrive twice when a worker stops at the wrong moment.
 */
class ExecutionEventRelay
{
    public const MAX_ATTEMPTS = 10;

    /** Must be longer than the PublishExecutionEvent timeout. */
    private const LEASE_SECONDS = 60;

    public function __construct(
        private readonly ExecutionEventPublisher $publisher,
        private readonly OperationalIncidents $incidents
    ) {}

    /** Executions with events to send, the longest waiting first. */
    public function waitingExecutions(int $limit = 200): Collection
    {
        return $this->due()
            ->join('execution_events', 'execution_events.id', '=', 'event_id')
            ->groupBy('execution_id')
            ->orderByRaw('min(event_id)')
            ->limit($limit)
            ->pluck('execution_id');
    }

    public function deliver(string $executionId): void
    {
        $execution = WorkflowExecution::find($executionId);
        $token = (string) Str::uuid();

        if (! $execution || ! $this->claim($execution, $token)) {
            return;
        }

        try {
            $this->publisher->publish(
                $execution->organization_id,
                $execution->id
            );
        } catch (Throwable $exception) {
            $this->tryLater($token, $exception);

            return;
        }

        $this->claimed($token)->update([
            'status' => 'delivered',
            'lease_token' => null,
            'lease_expires_at' => null,
            'last_error' => null,
            'delivered_at' => now(),
            'updated_at' => now(),
        ]);

        $this->incidents->resolve('broadcast_failed');
    }

    private function claim(WorkflowExecution $execution, string $token): bool
    {
        return DB::transaction(function () use ($execution, $token) {
            // One statement, so two workers can't claim the same event.
            $claimed = $this->due()
                ->whereIn('event_id', DB::table('execution_events')
                    ->where('execution_id', $execution->id)
                    ->select('id'))
                ->increment('attempts', 1, [
                    'status' => 'sending',
                    'lease_token' => $token,
                    'lease_expires_at' => now()->addSeconds(self::LEASE_SECONDS),
                    'updated_at' => now(),
                ]);

            if ($claimed) {
                $this->updateIncidents($execution, $token);
            }

            return $claimed > 0;
        });
    }

    /**
     * Only on the first attempt and together with the claim, so each failure
     * is counted once.
     */
    private function updateIncidents(
        WorkflowExecution $execution,
        string $token
    ): void {
        $results = $this->claimed($token)
            ->join('execution_events', 'execution_events.id', '=', 'event_id')
            ->where('attempts', 1)
            ->whereIn('event_type', ['execution.failed', 'execution.succeeded'])
            ->orderBy('event_id')
            ->get(['event_type', 'error_message', 'occurred_at']);

        foreach ($results as $result) {
            $at = Carbon::parse($result->occurred_at);

            $result->event_type === 'execution.failed'
                ? $this->incidents->record(
                    'execution_failed',
                    $result->error_message ?? 'The run failed.',
                    $execution->organization_id,
                    $execution->workflow_id,
                    $execution->id,
                    at: $at
                )
                : $this->incidents->resolve(
                    'execution_failed',
                    $execution->organization_id,
                    $execution->workflow_id,
                    $at
                );
        }
    }

    private function tryLater(string $token, Throwable $exception): void
    {
        // The message of the exception can contain a signed URL.
        $error = class_basename($exception);

        $release = [
            'lease_token' => null,
            'lease_expires_at' => null,
            'last_error' => $error,
            'updated_at' => now(),
        ];

        $attempts = (int) $this->claimed($token)->max('attempts');

        $this->claimed($token)
            ->where('attempts', '>=', self::MAX_ATTEMPTS)
            ->update(['status' => 'failed'] + $release);

        $this->claimed($token)->update([
            'status' => 'pending',
            'available_at' => now()->addSeconds(
                min(300, 5 * 2 ** max(0, $attempts - 1))
            ),
        ] + $release);

        $this->incidents->record(
            'broadcast_failed',
            "Live updates could not be sent ({$error}).",
            severity: 'critical'
        );
    }

    private function claimed(string $token): Builder
    {
        return DB::table('execution_event_deliveries')
            ->where('lease_token', $token);
    }

    /** New ones, and those whose worker stopped before it was done. */
    private function due(): Builder
    {
        return DB::table('execution_event_deliveries')->where(
            fn (Builder $query) => $query
                ->where(fn (Builder $pending) => $pending
                    ->where('status', 'pending')
                    ->where('available_at', '<=', now()))
                ->orWhere(fn (Builder $stopped) => $stopped
                    ->where('status', 'sending')
                    ->where('lease_expires_at', '<=', now()))
        );
    }
}
