<?php

namespace App\Services\AI\Providers;

use App\Contracts\AI\AIProviderInterface;
use App\Services\AI\DTO\AiRequest;
use App\Services\AI\DTO\AiResponse;
use App\Services\AI\ProviderHttp;
use App\Services\AI\ProviderLocation;

/**
 * Providers that offer the Chat Completions format. They differ in the address
 * and a few fields, see AiProviderRegistry.
 */
class ChatCompletionsProvider implements AIProviderInterface
{
    /**
     * @param  string  $url  "{location}" is replaced by the credential's location.
     * @param  bool  $strictSchema  Without it the provider only promises JSON,
     *                              and the schema is described in the prompt.
     */
    public function __construct(
        private readonly ProviderHttp $http,

        private readonly string $provider,

        private readonly string $url,

        private readonly string $limitField = 'max_tokens',

        private readonly array $extra = [],

        private readonly bool $strictSchema = true,

        private readonly bool $schemaInPrompt = false
    ) {}

    public function generate(
        AiRequest $request,

        #[\SensitiveParameter]
        string $apiKey
    ): AiResponse {
        $url = str_contains($this->url, '{location}')
            ? str_replace(
                '{location}',
                ProviderLocation::require($this->provider, $request->location),
                $this->url
            )
            : $this->url;

        $data = $this->http->post(
            $url,

            [
                'Authorization' => 'Bearer '.$apiKey,
            ],

            $this->body($request),

            $request->timeout
        );

        $choice = $data['choices'][0] ?? [];

        $message = $choice['message'] ?? [];

        $finish = $choice['finish_reason'] ?? null;

        $text = $this->text($message['content'] ?? null);

        $refused = $finish === 'content_filter'
            || ! empty($message['refusal']);

        $usage = $data['usage'] ?? [];

        return new AiResponse(
            text: $text,

            complete: $finish === 'stop'
                && ! $refused
                && trim($text) !== '',

            inputTokens: $usage['prompt_tokens'] ?? null,

            outputTokens: $usage['completion_tokens'] ?? null,

            responseId: $data['id'] ?? null,

            cachedInputTokens: $usage['prompt_tokens_details']['cached_tokens']
                ?? null,

            incompleteReason: match (true) {
                $refused => 'refused',
                $finish === 'length' => 'length',
                default => null,
            }
        );
    }

    private function body(AiRequest $request): array
    {
        $describeSchema = $this->schemaInPrompt || ! $this->strictSchema;

        $body = [
            'model' => $request->model,

            'messages' => [
                [
                    'role' => 'system',
                    'content' => $describeSchema
                        ? $request->instructionsWithSchema()
                        : $request->instructions,
                ],
                [
                    'role' => 'user',
                    'content' => $request->images === []
                        ? $request->input
                        : [
                            ...array_map(static fn (array $image) => [
                                'type' => 'image_url',
                                'image_url' => [
                                    'url' => "data:{$image['type']};base64,{$image['data']}",
                                ],
                            ], $request->images),
                            ['type' => 'text', 'text' => $request->input],
                        ],
                ],
            ],

            $this->limitField => $request->maxOutputTokens,

            ...$this->extra,
        ];

        if ($request->schema !== null) {
            $body['response_format'] = $this->strictSchema
                ? [
                    'type' => 'json_schema',

                    'json_schema' => [
                        'name' => 'workflow_result',

                        'strict' => true,

                        'schema' => $request->schema,
                    ],
                ]
                : ['type' => 'json_object'];
        }

        return $body;
    }

    private function text(mixed $content): string
    {
        // Mistral answers in parts when the model reasons first.
        if (is_array($content)) {
            $content = implode('', array_map(
                static fn ($part) => ($part['type'] ?? null) === 'text'
                    ? ($part['text'] ?? '')
                    : '',
                $content
            ));
        }

        // Some models write their reasoning in front of the answer.
        return preg_replace(
            '#^\s*<(reasoning|think)>.*?</\1>\s*#s',
            '',
            is_string($content) ? $content : ''
        ) ?? '';
    }
}
