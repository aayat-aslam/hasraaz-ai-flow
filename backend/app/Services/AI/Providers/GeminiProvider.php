<?php

namespace App\Services\AI\Providers;

use App\Contracts\AI\AIProviderInterface;
use App\Services\AI\DTO\AiRequest;
use App\Services\AI\DTO\AiResponse;
use App\Services\AI\ProviderHttp;

class GeminiProvider implements AIProviderInterface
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
            'systemInstruction' => [
                'parts' => [
                    [
                        'text' => $request->instructions,
                    ],
                ],
            ],

            'contents' => [
                [
                    'role' => 'user',

                    'parts' => [
                        ...array_map(static fn (array $image) => [
                            'inlineData' => [
                                'mimeType' => $image['type'],
                                'data' => $image['data'],
                            ],
                        ], $request->images),
                        [
                            'text' => $request->input,
                        ],
                    ],
                ],
            ],

            'generationConfig' => [
                'maxOutputTokens' => $request->maxOutputTokens,
            ],
        ];

        if ($request->schema !== null) {
            $body['generationConfig']['responseMimeType'] =
                'application/json';

            $body['generationConfig']['responseJsonSchema'] =
                $request->schema;
        }

        $model = rawurlencode($request->model);

        $data = $this->http->post(
            "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent",

            [
                'x-goog-api-key' => $apiKey,
            ],

            $body,

            $request->timeout
        );

        $candidate = $data['candidates'][0] ?? [];

        $text = '';

        foreach (
            $candidate['content']['parts'] ?? [] as $part
        ) {
            if (($part['thought'] ?? false) === true) {
                continue;
            }

            $text .= $part['text'] ?? '';
        }

        $usage = $data['usageMetadata'] ?? [];

        $inputTokens =
            $usage['promptTokenCount'] ?? null;

        $outputTokens = null;

        if (
            isset($usage['totalTokenCount']) &&
            $inputTokens !== null
        ) {
            $outputTokens = max(
                0,
                $usage['totalTokenCount'] - $inputTokens
            );

        } elseif (isset($usage['candidatesTokenCount'])) {
            $outputTokens =
                $usage['candidatesTokenCount']
                + ($usage['thoughtsTokenCount'] ?? 0);
        }

        return new AiResponse(
            text: $text,

            complete: ($candidate['finishReason'] ?? null) === 'STOP'
            && trim($text) !== '',

            inputTokens: $inputTokens,

            outputTokens: $outputTokens,

            responseId: $data['responseId'] ?? null,

            cachedInputTokens: $usage['cachedContentTokenCount'] ?? null,

            incompleteReason: match (true) {
                ($candidate['finishReason'] ?? null)
                    === 'MAX_TOKENS' => 'length',
                in_array(
                    $candidate['finishReason'] ?? null,
                    ['SAFETY', 'PROHIBITED_CONTENT', 'BLOCKLIST'],
                    true
                ),
                isset($data['promptFeedback']['blockReason']) => 'refused',
                default => null,
            }
        );
    }
}
