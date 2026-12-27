<?php

namespace App\Services\AI;

use App\Contracts\AI\AIProviderInterface;
use App\Services\AI\Providers\OpenAIProvider;
use App\Services\AI\Providers\AnthropicProvider;
use App\Services\AI\Providers\GeminiProvider;
use InvalidArgumentException;

class AiProviderRegistry
{
    public function __construct(
        private readonly OpenAIProvider $openai,

        private readonly AnthropicProvider $anthropic,

        private readonly GeminiProvider $gemini
    ) {}

    public function resolve(
        string $provider
    ): AIProviderInterface {
        return match ($provider) {
            'openai' => $this->openai,

            'anthropic' => $this->anthropic,

            'gemini' => $this->gemini,

            default => throw new InvalidArgumentException(
                'Unsupported AI provider.'
            ),
        };
    }
}
