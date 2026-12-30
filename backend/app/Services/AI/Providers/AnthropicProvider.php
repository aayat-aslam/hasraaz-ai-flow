<?php

namespace App\Services\AI\Providers;

use App\Contracts\AI\AIProviderInterface;
use App\Services\AI\DTO\AiRequest;
use App\Services\AI\DTO\AiResponse;
use App\Services\AI\ProviderHttp;

class AnthropicProvider implements AIProviderInterface
{
    public function __construct(
        private readonly ProviderHttp $http
    ) {}

    public function generate(
        AiRequest $request,

        #[\SensitiveParameter]
        string $apiKey
    ): AiResponse {
        $body = [
            'model' => $request->model,

            'max_tokens' => $request->maxOutputTokens,

            'system' => $request->instructions,

            'messages' => [
                [
                    'role' => 'user',
                    'content' => $request->images === []
                        ? $request->input
                        : [
                            ...array_map(static fn (array $image) => [
                                'type' => 'image',
                                'source' => [
                                    'type' => 'base64',
                                    'media_type' => $image['type'],
                                    'data' => $image['data'],
                                ],
                            ], $request->images),
                            ['type' => 'text', 'text' => $request->input],
                        ],
                ],
            ],
        ];

        if ($request->schema !== null) {
            $body['output_config'] = [
                'format' => [
                    'type' => 'json_schema',
                    'schema' => $request->schema,
                ],
            ];
        }

        $data = $this->http->post(
            'https://api.anthropic.com/v1/messages',

            [
                'Authorization' => 'Bearer '.$apiKey,

                'anthropic-version' => config('ai.anthropic_version'),
            ],

            $body,

            $request->timeout
        );

        $text = '';

        foreach ($data['content'] ?? [] as $block) {
            if (($block['type'] ?? null) === 'text') {
                $text .= $block['text'] ?? '';
            }
        }

        $usage = $data['usage'] ?? [];

        $cacheRead =
            $usage['cache_read_input_tokens'] ?? 0;

        $cacheCreation =
            $usage['cache_creation_input_tokens'] ?? 0;

        $inputTokens = isset($usage['input_tokens'])
            ? $usage['input_tokens']
            + $cacheRead
            + $cacheCreation
            : null;

        return new AiResponse(
            text: $text,

            complete: ($data['stop_reason'] ?? null) === 'end_turn'
            && trim($text) !== '',

            inputTokens: $inputTokens,

            outputTokens: $usage['output_tokens'] ?? null,

            responseId: $data['id'] ?? null,

            cachedInputTokens: $cacheRead,

            cacheCreationTokens: $cacheCreation,

            incompleteReason: match ($data['stop_reason'] ?? null) {
                'max_tokens' => 'length',
                'refusal' => 'refused',
                default => null,
            }
        );
    }
}
