<?php

namespace App\Services\Assistant;

use App\Contracts\Assistant\AssistantProvider;
use App\Services\AI\AiProviderRegistry;
use App\Services\AI\DTO\AiRequest;

final class AssistantProviderAdapter implements AssistantProvider
{
    public function __construct(
        private AiProviderRegistry $registry
    ) {}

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
    ): array {
        $request = new AiRequest(
            $model,

            $instructions,

            $input,

            $maxOutputTokens,

            $schema,

            timeout: config('assistant.http_timeout'),

            location: $location
        );

        $response = $this->registry
            ->resolve($provider)
            ->generate(
                $request,
                $apiKey
            );

        return [
            'text' => $response->text,

            'complete' => $response->complete,

            'input_tokens' => $response->inputTokens,

            'output_tokens' => $response->outputTokens,

            'response_id' => $response->responseId,
        ];
    }
}
