<?php

namespace App\Services\AI\DTO;

final readonly class AiResponse
{
    public function __construct(
        public string $text,

        public bool $complete,

        public ?int $inputTokens,

        public ?int $outputTokens,

        public ?string $responseId = null,

        public ?int $cachedInputTokens = null,

        public ?int $cacheCreationTokens = null,

        // Why the answer is incomplete: "length", "refused" or null.
        public ?string $incompleteReason = null,

        // An MP3 file, only from speech models.
        public ?string $audio = null,
    ) {}
}
