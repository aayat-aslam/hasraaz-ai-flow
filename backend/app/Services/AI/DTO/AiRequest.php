<?php

namespace App\Services\AI\DTO;

final readonly class AiRequest
{
    public function __construct(
        public string $model,

        public string $instructions,

        public string $input,

        public int $maxOutputTokens,

        public ?array $schema = null,

        /** @var list<array{type: string, data: string}> Base64 data. */
        public array $images = [],
    ) {}
}
