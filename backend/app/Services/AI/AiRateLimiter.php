<?php

namespace App\Services\AI;

use App\Exceptions\Execution\NodeFailedException;
use App\Exceptions\Execution\RetryableNodeException;
use Illuminate\Support\Facades\DB;

class AiRateLimiter
{
    public function reserve(
        string $organizationId,
        string $provider
    ): void {
        $limit = (int) config(
            'ai.requests_per_minute'
        );

        if ($limit <= 0) {
            throw new NodeFailedException(
                'AI requests are turned off.'
            );
        }

        $bucket = now()->startOfMinute();

        $result = DB::selectOne(
            '
            INSERT INTO ai_rate_windows (
                organization_id,
                provider,
                bucket,
                requests
            )
            VALUES (?, ?, ?, 1)

            ON CONFLICT (
                organization_id,
                provider,
                bucket
            )
            DO UPDATE SET
                requests = ai_rate_windows.requests + 1

            WHERE ai_rate_windows.requests < ?

            RETURNING requests
            ',
            [
                $organizationId,
                $provider,
                $bucket,
                $limit,
            ],
            false
        );

        if (! $result) {
            throw new RetryableNodeException(
                "Waiting for your organization's AI request limit.",
                // Until the next one-minute window.
                retryAfter: 61 - now()->second,
                countsAsAttempt: false
            );
        }
    }
}
