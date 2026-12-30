<?php

namespace App\Services\AI\Providers;

use App\Services\AI\DTO\AiRequest;
use App\Services\AI\ProviderLocation;

/**
 * Microsoft Foundry offers OpenAI's Responses API on the customer's own Azure
 * resource. The model is the name of the deployment there.
 */
class MicrosoftProvider extends OpenAIProvider
{
    protected function url(AiRequest $request): string
    {
        $resource = ProviderLocation::require('microsoft', $request->location);

        return "https://{$resource}.openai.azure.com/openai/v1/responses";
    }

    protected function headers(
        #[\SensitiveParameter]
        string $apiKey
    ): array {
        return ['api-key' => $apiKey];
    }
}
