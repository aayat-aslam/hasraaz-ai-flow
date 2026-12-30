<?php

namespace App\Services\AI\Providers;

use App\Services\AI\DTO\AiRequest;

/**
 * Perplexity's Agent API follows OpenAI's Responses API, except for the
 * answer format. It searches the web only when the tool is given.
 */
class PerplexityProvider extends OpenAIProvider
{
    protected function url(AiRequest $request): string
    {
        return 'https://api.perplexity.ai/v1/agent';
    }

    protected function body(AiRequest $request): array
    {
        $body = parent::body($request);

        unset($body['text']);

        if (is_array($body['input'])) {
            $body['input'][0]['type'] = 'message';
        }

        $body['tools'] = [['type' => 'web_search']];

        // Enough for a search and the answer.
        $body['max_steps'] = 3;

        if ($request->schema !== null) {
            $body['instructions'] = $request->instructionsWithSchema();

            $body['response_format'] = [
                'type' => 'json_schema',

                'json_schema' => [
                    'name' => 'workflow_result',

                    'schema' => $request->schema,
                ],
            ];
        }

        return $body;
    }
}
