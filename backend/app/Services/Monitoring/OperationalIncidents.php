<?php

namespace App\Services\Monitoring;

use DateTimeInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Counts repeats of the same problem on one row. What makes it the same is
 * its type, organization, workflow and source, such as a queue. Leave the
 * organization out for a problem of the platform, which customers never see.
 */
class OperationalIncidents
{
    public function record(
        string $type,
        string $message,
        ?string $organizationId = null,
        ?string $workflowId = null,
        ?string $executionId = null,
        string $severity = 'error',
        ?DateTimeInterface $at = null,
        ?string $source = null
    ): void {
        $at ??= now();
        $fingerprint = $this->fingerprint($type, $organizationId, $workflowId, $source);

        $latest = [
            'last_execution_id' => $executionId,
            'severity' => $severity,
            'status' => 'open',
            'message' => $message,
            'last_seen_at' => $at,
            'resolved_at' => null,
            'updated_at' => now(),
        ];

        $repeat = fn () => DB::table('monitoring_incidents')
            ->where('fingerprint', $fingerprint)
            ->increment('occurrences', 1, $latest);

        if ($repeat()) {
            return;
        }

        $created = DB::table('monitoring_incidents')->insertOrIgnore([
            'id' => (string) Str::uuid(),
            'organization_id' => $organizationId,
            'workflow_id' => $workflowId,
            'fingerprint' => $fingerprint,
            'type' => $type,
            'first_seen_at' => $at,
            'created_at' => now(),
            ...$latest,
        ]);

        // Another worker has just created it.
        if (! $created) {
            $repeat();
        }
    }

    /** Does nothing when the problem was seen again after $at. */
    public function resolve(
        string $type,
        ?string $organizationId = null,
        ?string $workflowId = null,
        ?DateTimeInterface $at = null
    ): void {
        $at ??= now();

        DB::table('monitoring_incidents')
            ->where('fingerprint', $this->fingerprint($type, $organizationId, $workflowId))
            ->where('status', 'open')
            ->where('last_seen_at', '<=', $at)
            ->update([
                'status' => 'resolved',
                'resolved_at' => $at,
                'updated_at' => now(),
            ]);
    }

    private function fingerprint(
        string $type,
        ?string $organizationId,
        ?string $workflowId,
        ?string $source = null
    ): string {
        return hash('sha256', "{$organizationId}|{$type}|{$workflowId}".
            ($source === null ? '' : "|{$source}"));
    }
}
