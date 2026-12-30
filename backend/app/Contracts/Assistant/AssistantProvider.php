<?php

namespace App\Contracts\Assistant;

interface AssistantProvider
{
    /**
     * @return array{
     *     text: string,
     *     complete: bool,
     *     input_tokens: ?int,
     *     output_tokens: ?int,
     *     response_id: ?string
     * }
     */
    public function generate(
        string $provider,
        string $model,
        #[\SensitiveParameter]
        string $apiKey,
        string $instructions,
        string $input,
        int $maxOutputTokens,
        array $schema,
        ?string $location = null
    ): array;
}
