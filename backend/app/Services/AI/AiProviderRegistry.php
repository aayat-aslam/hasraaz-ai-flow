<?php

namespace App\Services\AI;

use App\Contracts\AI\AIProviderInterface;
use App\Services\AI\Providers\AnthropicProvider;
use App\Services\AI\Providers\ChatCompletionsProvider;
use App\Services\AI\Providers\ElevenLabsProvider;
use App\Services\AI\Providers\GeminiProvider;
use App\Services\AI\Providers\MicrosoftProvider;
use App\Services\AI\Providers\OpenAIProvider;
use App\Services\AI\Providers\PerplexityProvider;
use InvalidArgumentException;

class AiProviderRegistry
{
    public function __construct(
        private readonly OpenAIProvider $openai,

        private readonly AnthropicProvider $anthropic,

        private readonly GeminiProvider $gemini,

        private readonly MicrosoftProvider $microsoft,

        private readonly PerplexityProvider $perplexity,

        private readonly ElevenLabsProvider $elevenlabs,

        private readonly ProviderHttp $http
    ) {}

    public function resolve(
        string $provider
    ): AIProviderInterface {
        return match ($provider) {
            'openai' => $this->openai,

            'anthropic' => $this->anthropic,

            'gemini' => $this->gemini,

            'microsoft' => $this->microsoft,

            'perplexity' => $this->perplexity,

            'elevenlabs' => $this->elevenlabs,

            // Has no schema support, and reasons at length unless told not to.
            'deepseek' => new ChatCompletionsProvider(
                $this->http,
                $provider,
                'https://api.deepseek.com/chat/completions',
                extra: ['thinking' => ['type' => 'disabled']],
                strictSchema: false
            ),

            'mistral' => new ChatCompletionsProvider(
                $this->http,
                $provider,
                'https://api.mistral.ai/v1/chat/completions'
            ),

            // Streams the answer unless told not to.
            'nvidia' => new ChatCompletionsProvider(
                $this->http,
                $provider,
                'https://integrate.api.nvidia.com/v1/chat/completions',
                extra: ['stream' => false]
            ),

            // Reasoning counts towards the output limit, and is high unless set.
            'meta' => new ChatCompletionsProvider(
                $this->http,
                $provider,
                'https://api.meta.ai/v1/chat/completions',
                limitField: 'max_completion_tokens',
                extra: ['reasoning_effort' => 'low']
            ),

            // Amazon Bedrock.
            'aws' => new ChatCompletionsProvider(
                $this->http,
                $provider,
                'https://bedrock-runtime.{location}.amazonaws.com/openai/v1/chat/completions',
                limitField: 'max_completion_tokens'
            ),

            // Together advises to describe the schema in the prompt as well.
            'together' => new ChatCompletionsProvider(
                $this->http,
                $provider,
                'https://api.together.ai/v1/chat/completions',
                schemaInPrompt: true
            ),

            default => throw new InvalidArgumentException(
                'Unsupported AI provider.'
            ),
        };
    }
}
