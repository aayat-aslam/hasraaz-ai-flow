<?php

namespace Tests\Feature\Assistant;

use App\Contracts\Assistant\AssistantProvider;
use App\Exceptions\AI\ProviderRequestException;
use App\Jobs\Assistant\ProcessAssistantGeneration;
use App\Services\Assistant\AssistantGraphSchema;
use App\Services\Assistant\AssistantProviderAdapter;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class AssistantProviderTest extends TestCase
{
    private function generate(string $provider): array
    {
        return app(AssistantProvider::class)->generate(
            $provider, 'model-1', 'key-1', 'Plan it.', 'A workflow', 512, app(AssistantGraphSchema::class)->schema()
        );
    }

    public function test_the_adapter_is_bound_once(): void
    {
        $this->assertInstanceOf(AssistantProviderAdapter::class, app(AssistantProvider::class));
        $this->assertSame(app(AssistantProvider::class), app(AssistantProvider::class));
    }

    public static function providers(): array
    {
        return [
            'openai' => ['openai', 'api.openai.com', 'text.format.schema', [
                'id' => 'r1', 'status' => 'completed',
                'output' => [['type' => 'message', 'content' => [['type' => 'output_text', 'text' => '{}']]]],
                'usage' => ['input_tokens' => 10, 'output_tokens' => 5],
            ]],
            'anthropic' => ['anthropic', 'api.anthropic.com', 'output_config.format.schema', [
                'id' => 'r1', 'stop_reason' => 'end_turn',
                'content' => [['type' => 'text', 'text' => '{}']],
                'usage' => ['input_tokens' => 10, 'output_tokens' => 5],
            ]],
            'gemini' => ['gemini', 'generativelanguage.googleapis.com', 'generationConfig.responseJsonSchema', [
                'responseId' => 'r1',
                'candidates' => [['finishReason' => 'STOP', 'content' => ['parts' => [['text' => '{}']]]]],
                'usageMetadata' => ['promptTokenCount' => 10, 'totalTokenCount' => 15],
            ]],
        ];
    }

    #[DataProvider('providers')]
    public function test_it_uses_the_existing_provider(string $provider, string $host, string $schema, array $answer): void
    {
        Http::preventStrayRequests();
        $timeout = null;
        Http::fake(["https://{$host}/*" => function (Request $request, array $options) use ($answer, &$timeout) {
            $timeout = $options['timeout'];

            return Http::response($answer);
        }]);

        $this->assertSame([
            'text' => '{}', 'complete' => true, 'input_tokens' => 10, 'output_tokens' => 5, 'response_id' => 'r1',
        ], $this->generate($provider));

        $this->assertSame(config('assistant.http_timeout'), $timeout);
        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request) => data_get($request->data(), $schema) === app(AssistantGraphSchema::class)->schema()
            && str_contains($request->body(), 'Plan it.')
            && str_contains($request->body(), 'A workflow')
            && str_contains($request->body(), '512'));
    }

    public function test_each_time_limit_leaves_room_for_the_one_before(): void
    {
        $limits = [
            config('assistant.http_timeout'),
            (new ProcessAssistantGeneration('a'))->timeout,
            config('horizon.defaults.assistant-supervisor.timeout'),
            config('assistant.lease_seconds'),
            config('queue.connections.redis.retry_after'),
        ];

        $sorted = array_unique($limits);
        sort($sorted);
        $this->assertSame($sorted, $limits);
    }

    public function test_a_refused_request_keeps_its_reason(): void
    {
        Http::preventStrayRequests();
        Http::fake(['https://api.openai.com/*' => Http::response([], 401)]);

        try {
            $this->generate('openai');
            $this->fail('It must fail.');
        } catch (ProviderRequestException $exception) {
            $this->assertSame(['rejected', 'provider_http_401'], [$exception->outcome, $exception->errorCode]);
        }
    }

    public function test_an_unknown_provider_is_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->generate('other');
    }
}
