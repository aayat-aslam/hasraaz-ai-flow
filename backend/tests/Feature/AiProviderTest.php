<?php

namespace Tests\Feature;

use App\Services\AI\AiProviderRegistry;
use App\Services\AI\DTO\AiRequest;
use App\Services\AI\StructuredSchema;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AiProviderTest extends TestCase
{
    private function request(): AiRequest
    {
        return new AiRequest(
            model: 'test-model',

            instructions: 'Classify the input.',

            input: '{"message":"Purchase enquiry"}',

            maxOutputTokens: 512,

            schema: StructuredSchema::compile(
                '{"category":"string"}'
            )
        );
    }

    public function test_openai_adapter(): void
    {
        Http::preventStrayRequests();

        Http::fake([
            'https://api.openai.com/v1/responses' =>
                Http::response([
                    'id' => 'response-test',
                    'status' => 'completed',

                    'output' => [
                        [
                            'type' => 'message',

                            'content' => [
                                [
                                    'type' => 'output_text',

                                    'text' =>
                                        '{"category":"sales"}',
                                ],
                            ],
                        ],
                    ],

                    'usage' => [
                        'input_tokens' => 100,
                        'output_tokens' => 20,
                    ],
                ], 200),
        ]);

        $result = app(AiProviderRegistry::class)
            ->resolve('openai')
            ->generate(
                $this->request(),
                'fake-openai-key'
            );

        $this->assertTrue($result->complete);

        $this->assertSame(100, $result->inputTokens);

        $this->assertSame(20, $result->outputTokens);

        Http::assertSentCount(1);
    }

    public function test_anthropic_adapter(): void
    {
        Http::preventStrayRequests();

        Http::fake([
            'https://api.anthropic.com/v1/messages' =>
                Http::response([
                    'id' => 'message-test',

                    'stop_reason' => 'end_turn',

                    'content' => [
                        [
                            'type' => 'text',

                            'text' =>
                                '{"category":"sales"}',
                        ],
                    ],

                    'usage' => [
                        'input_tokens' => 100,
                        'output_tokens' => 20,
                        'cache_read_input_tokens' => 10,
                        'cache_creation_input_tokens' => 5,
                    ],
                ], 200),
        ]);

        $result = app(AiProviderRegistry::class)
            ->resolve('anthropic')
            ->generate(
                $this->request(),
                'fake-anthropic-key'
            );

        $this->assertTrue($result->complete);

        $this->assertSame(115, $result->inputTokens);

        $this->assertSame(20, $result->outputTokens);

        Http::assertSentCount(1);
    }

    public function test_gemini_adapter(): void
    {
        Http::preventStrayRequests();

        Http::fake([
            'https://generativelanguage.googleapis.com/*' =>
                Http::response([
                    'responseId' => 'gemini-test',

                    'candidates' => [
                        [
                            'finishReason' => 'STOP',

                            'content' => [
                                'parts' => [
                                    [
                                        'text' =>
                                            '{"category":"sales"}',
                                    ],
                                ],
                            ],
                        ],
                    ],

                    'usageMetadata' => [
                        'promptTokenCount' => 100,
                        'candidatesTokenCount' => 20,
                        'thoughtsTokenCount' => 10,
                        'totalTokenCount' => 130,
                    ],
                ], 200),
        ]);

        $result = app(AiProviderRegistry::class)
            ->resolve('gemini')
            ->generate(
                $this->request(),
                'fake-gemini-key'
            );

        $this->assertTrue($result->complete);

        $this->assertSame(100, $result->inputTokens);

        $this->assertSame(30, $result->outputTokens);

        Http::assertSentCount(1);
    }
}
