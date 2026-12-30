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

        // Seconds. Without it, ai.http_timeout.
        public ?int $timeout = null,

        // The Azure resource name or AWS region of the credential.
        public ?string $location = null,

        // Only for speech.
        public ?string $voice = null,
    ) {}

    /** For providers that need or advise a description of the JSON answer. */
    public function instructionsWithSchema(): string
    {
        if ($this->schema === null) {
            return $this->instructions;
        }

        return $this->instructions
            ."\n\nAnswer only with a JSON object that matches this JSON Schema:\n"
            .json_encode(
                $this->schema,
                JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
            );
    }
}
