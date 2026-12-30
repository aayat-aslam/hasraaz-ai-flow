<?php

namespace App\Console\Commands;

use App\Jobs\Assistant\ProcessAssistantGeneration;
use App\Services\Assistant\AssistantGenerationProcessor;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class DispatchAssistantGenerations extends Command
{
    protected $signature =
        'assistant:dispatch';

    protected $description =
        'Recover queued assistant requests and expired worker leases';

    public function handle(
        AssistantGenerationProcessor $processor
    ): int {
        $expired = DB::table(
            'assistant_generations'
        )
            ->where('status', 'running')
            ->where(
                'lease_expires_at',
                '<=',
                now()
            )
            ->limit(100)
            ->pluck('id');

        foreach ($expired as $id) {
            $processor->expire($id);
        }

        $queued = DB::table(
            'assistant_generations'
        )
            ->where('status', 'queued')
            ->where('available_at', '<=', now())
            ->orderBy('available_at')
            ->limit(100)
            ->pluck('id');

        foreach ($queued as $id) {
            ProcessAssistantGeneration::dispatch(
                $id
            );
        }

        DB::table('assistant_rate_windows')
            ->where(
                'bucket_at',
                '<',
                now()->subDay()
            )
            ->delete();

        $this->info(
            "Dispatched {$queued->count()} assistant generations."
        );

        return self::SUCCESS;
    }
}
