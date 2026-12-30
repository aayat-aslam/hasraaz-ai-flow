<?php

namespace App\Services\Assistant;

use Illuminate\Support\Facades\DB;

final class AssistantRateLimiter
{
    public function acquire(
        string $organizationId,
        string $provider
    ): void {
        $bucket = now()
            ->utc()
            ->startOfMinute();

        $limit = (int) config(
            'assistant.requests_per_provider_per_minute'
        );

        $row = DB::selectOne('
            INSERT INTO assistant_rate_windows (
                organization_id,
                provider,
                bucket_at,
                request_count
            )
            VALUES (?, ?, ?, 1)

            ON CONFLICT (
                organization_id,
                provider,
                bucket_at
            )
            DO UPDATE SET
                request_count =
                    assistant_rate_windows.request_count + 1

            WHERE
                assistant_rate_windows.request_count < ?

            RETURNING request_count
        ', [
            $organizationId,

            $provider,

            $bucket,

            $limit,
        ]);

        abort_unless(
            $row,
            429,
            'Assistant rate limit exceeded.'
        );
    }
}
