<?php

namespace App\Services\AI\Providers;

use App\Contracts\AI\AIProviderInterface;
use App\Services\AI\DTO\AiRequest;
use App\Services\AI\DTO\AiResponse;
use App\Services\AI\ProviderHttp;

class OpenAIProvider implements AIProviderInterface
{
    public function __construct(
        private readonly ProviderHttp $http
    ) {}

    public function generate(
        AiRequest $request,

        #[\SensitiveParameter]
        string $apiKey
    ): AiResponse {
        $data = $this->http->post(
            $this->url($request),

            $this->headers($apiKey),

            $this->body($request),

            $request->timeout
        );

        $text = '';

        $refused = false;

        foreach ($data['output'] ?? [] as $item) {
            if (($item['type'] ?? null) !== 'message') {
                continue;
            }

            foreach ($item['content'] ?? [] as $content) {
                if (($content['type'] ?? null) === 'output_text') {
                    $text .= $content['text'] ?? '';
                }

                if (($content['type'] ?? null) === 'refusal') {
                    $refused = true;
                }
            }
        }

        $usage = $data['usage'] ?? [];

        return new AiResponse(
            text: $text,

            complete: ($data['status'] ?? null) === 'completed'
            && ! $refused
            && trim($text) !== '',

            inputTokens: $usage['input_tokens'] ?? null,

            outputTokens: $usage['output_tokens'] ?? null,

            responseId: $data['id'] ?? null,

            cachedInputTokens: $usage['input_tokens_details']['cached_tokens']
            ?? null,

            incompleteReason: match (true) {
                $refused,
                ($data['incomplete_details']['reason'] ?? null)
                    === 'content_filter' => 'refused',
                ($data['incomplete_details']['reason'] ?? null)
                    === 'max_output_tokens' => 'length',
                default => null,
            }
        );
    }

    protected function body(AiRequest $request): array
    {
        $body = [
            'model' => $request->model,

            'instructions' => $request->instructions,

            'input' => $request->images === []
                ? $request->input
                : [[
                    'role' => 'user',
                    'content' => [
                        ...array_map(static fn (array $image) => [
                            'type' => 'input_image',
                            'image_url' => "data:{$image['type']};base64,{$image['data']}",
                        ], $request->images),
                        ['type' => 'input_text', 'text' => $request->input],
                    ],
                ]],

            'max_output_tokens' => $request->maxOutputTokens,

            'store' => false,
        ];

        if ($request->schema !== null) {
            $body['text'] = [
                'format' => [
                    'type' => 'json_schema',

                    'name' => 'workflow_result',

                    'strict' => true,

                    'schema' => $request->schema,
                ],
            ];
        }

        return $body;
    }

    protected function url(AiRequest $request): string
    {
        return 'https://api.openai.com/v1/responses';
    }

    protected function headers(
        #[\SensitiveParameter]
        string $apiKey
    ): array {
        return ['Authorization' => 'Bearer '.$apiKey];
    }
}
