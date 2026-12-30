<?php

namespace App\Jobs\Assistant;

use App\Services\Assistant\AssistantGenerationProcessor;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

final class ProcessAssistantGeneration implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 60;

    public int $uniqueFor = 90;

    public function __construct(
        public string $generationId
    ) {
        $this->onQueue('assistant');
    }

    public function uniqueId(): string
    {
        return $this->generationId;
    }

    public function handle(
        AssistantGenerationProcessor $processor
    ): void {
        $processor->process(
            $this->generationId
        );
    }
}
