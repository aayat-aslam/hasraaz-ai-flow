<?php

namespace App\Services\Monitoring;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class DashboardAnalytics
{
    /** The last $days days in UTC, including today. */
    public function for(string $organizationId, int $days): array
    {
        $from = now()->startOfDay()->subDays($days - 1);

        $runs = fn () => DB::table('workflow_executions')
            ->where('workflow_executions.organization_id', $organizationId)
            ->where('workflow_executions.created_at', '>=', $from);

        return [
            'period' => ['days' => $days, 'from' => $from, 'to' => now()],
            'summary' => $this->summary($runs()),
            // Also those that started before the period.
            'active' => $this->active($organizationId),
            'daily' => $this->daily($runs(), $from, $days),
            'failing_workflows' => $this->failingWorkflows($runs()),
            'incidents' => $this->incidents($organizationId),
        ];
    }

    private function summary(Builder $runs): array
    {
        $seconds = DB::getDriverName() === 'pgsql'
            ? 'extract(epoch from finished_at - started_at)'
            : '(julianday(finished_at) - julianday(started_at)) * 86400';

        $totals = $runs->selectRaw(
            "count(*) as total,
            {$this->counts()},
            avg(case when status = 'succeeded' then {$seconds} end) as seconds"
        )->first();

        $succeeded = (int) $totals->succeeded;
        $ended = $succeeded + (int) $totals->failed;

        return [
            'total' => (int) $totals->total,
            'succeeded' => $succeeded,
            'failed' => (int) $totals->failed,
            'cancelled' => (int) $totals->cancelled,
            // Null without runs to judge. Cancelled ones say nothing.
            'success_rate' => $ended
                ? round($succeeded / $ended * 100, 1)
                : null,
            'average_seconds' => $totals->seconds === null
                ? null
                : round((float) $totals->seconds, 1),
        ];
    }

    private function active(string $organizationId): array
    {
        $counts = DB::table('workflow_executions')
            ->where('organization_id', $organizationId)
            ->whereIn('status', ['queued', 'running'])
            ->groupBy('status')
            ->selectRaw('status, count(*) as total')
            ->pluck('total', 'status');

        return [
            'queued' => (int) ($counts['queued'] ?? 0),
            'running' => (int) ($counts['running'] ?? 0),
        ];
    }

    private function daily(Builder $runs, Carbon $from, int $days): Collection
    {
        $found = $runs
            ->selectRaw("date(created_at) as day, count(*) as total, {$this->counts()}")
            ->groupByRaw('date(created_at)')
            ->get()
            ->keyBy('day');

        // Days without runs too, so a chart has no gaps.
        return collect(range(0, $days - 1))->map(function (int $offset) use ($from, $found) {
            $day = $from->copy()->addDays($offset)->toDateString();

            return [
                'date' => $day,
                'total' => (int) ($found[$day]->total ?? 0),
                'succeeded' => (int) ($found[$day]->succeeded ?? 0),
                'failed' => (int) ($found[$day]->failed ?? 0),
                'cancelled' => (int) ($found[$day]->cancelled ?? 0),
            ];
        });
    }

    private function failingWorkflows(Builder $runs): Collection
    {
        return $runs
            ->join('workflows', 'workflows.id', '=', 'workflow_id')
            ->where('workflow_executions.status', 'failed')
            ->groupBy('workflows.id', 'workflows.name')
            ->selectRaw('workflows.id, workflows.name, count(*) as failed')
            ->orderByDesc('failed')
            ->orderBy('workflows.name')
            ->limit(5)
            ->get()
            ->map(fn (object $row) => [
                'workflow_id' => $row->id,
                'workflow_name' => $row->name,
                'failed' => (int) $row->failed,
            ]);
    }

    private function incidents(string $organizationId): array
    {
        $open = DB::table('monitoring_incidents')
            ->where('monitoring_incidents.organization_id', $organizationId)
            ->where('monitoring_incidents.status', 'open');

        return [
            'open' => (clone $open)->count(),
            'latest' => $open
                ->leftJoin('workflows', 'workflows.id', '=', 'workflow_id')
                ->orderByDesc('last_seen_at')
                ->orderBy('monitoring_incidents.id')
                ->limit(10)
                ->get(['monitoring_incidents.*', 'workflows.name as workflow_name'])
                ->map(fn (object $row) => [
                    'id' => $row->id,
                    'type' => $row->type,
                    'severity' => $row->severity,
                    'message' => $row->message,
                    'workflow_id' => $row->workflow_id,
                    'workflow_name' => $row->workflow_name,
                    'last_execution_id' => $row->last_execution_id,
                    'occurrences' => (int) $row->occurrences,
                    'first_seen_at' => Carbon::parse($row->first_seen_at),
                    'last_seen_at' => Carbon::parse($row->last_seen_at),
                ]),
        ];
    }

    private function counts(): string
    {
        return collect(['succeeded', 'failed', 'cancelled'])
            ->map(fn (string $status) => "sum(case when status = '{$status}' then 1 else 0 end) as {$status}")
            ->implode(', ');
    }
}
