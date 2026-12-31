<?php

namespace Tests\Feature;

use App\Exceptions\AI\ProviderRequestException;
use App\Models\AiCredential;
use App\Models\AiModel;
use App\Models\User;
use App\Services\AI\AiNodeConfiguration;
use App\Services\AI\AiProviderRegistry;
use App\Services\AI\DTO\AiRequest;
use App\Services\AI\DTO\AiResponse;
use App\Services\AI\StructuredSchema;
use App\Services\OrganizationService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class MoreAiProvidersTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
    }

    private function generate(
        string $provider,
        array $answer = [],
        ?string $location = null,
        bool $schema = true,
        int $status = 200
    ): AiResponse {
        Http::fake(['*' => Http::response($answer, $status)]);

        return app(AiProviderRegistry::class)->resolve($provider)->generate(new AiRequest(
            model: 'maker/model-1:0',
            instructions: 'Classify the input.',
            input: '{"message":"Hi"}',
            maxOutputTokens: 512,
            schema: $schema ? StructuredSchema::compile('{"category":"string"}') : null,
            location: $location
        ), 'fake-key');
    }

    private function answer(mixed $content, string $finish = 'stop'): array
    {
        return [
            'id' => 'chat-1',
            'choices' => [['finish_reason' => $finish, 'message' => ['content' => $content]]],
            'usage' => [
                'prompt_tokens' => 100,
                'completion_tokens' => 20,
                'prompt_tokens_details' => ['cached_tokens' => 40],
            ],
        ];
    }

    public static function chatProviders(): array
    {
        return [
            'deepseek' => ['deepseek', 'https://api.deepseek.com/chat/completions', 'max_tokens', 'json_object', true],
            'mistral' => ['mistral', 'https://api.mistral.ai/v1/chat/completions', 'max_tokens', 'json_schema', false],
            'nvidia' => ['nvidia', 'https://integrate.api.nvidia.com/v1/chat/completions', 'max_tokens', 'json_schema', false],
            'meta' => ['meta', 'https://api.meta.ai/v1/chat/completions', 'max_completion_tokens', 'json_schema', false],
            'aws' => ['aws', 'https://bedrock-runtime.ap-south-1.amazonaws.com/openai/v1/chat/completions', 'max_completion_tokens', 'json_schema', false, 'ap-south-1'],
            'together' => ['together', 'https://api.together.ai/v1/chat/completions', 'max_tokens', 'json_schema', true],
        ];
    }

    #[DataProvider('chatProviders')]
    public function test_chat_providers(
        string $provider,
        string $url,
        string $limit,
        string $format,
        bool $inPrompt,
        ?string $location = null
    ): void {
        $result = $this->generate($provider, $this->answer('{"category":"sales"}'), $location);

        $this->assertEquals(new AiResponse(
            text: '{"category":"sales"}',
            complete: true,
            inputTokens: 100,
            outputTokens: 20,
            responseId: 'chat-1',
            cachedInputTokens: 40
        ), $result);

        Http::assertSentCount(1);
        Http::assertSent(function (Request $request) use ($url, $limit, $format, $inPrompt) {
            $schema = StructuredSchema::compile('{"category":"string"}');

            $this->assertSame($url, $request->url());
            $this->assertTrue($request->hasHeader('Authorization', 'Bearer fake-key'));
            $this->assertSame('maker/model-1:0', $request['model']);
            $this->assertSame(512, $request[$limit]);
            $this->assertSame($format, $request['response_format']['type']);
            $this->assertSame(['system', 'user'], array_column($request['messages'], 'role'));
            $this->assertStringStartsWith('Classify the input.', $request['messages'][0]['content']);
            $this->assertSame($inPrompt, str_contains($request['messages'][0]['content'], json_encode($schema)));
            $this->assertSame('{"message":"Hi"}', $request['messages'][1]['content']);

            if ($format === 'json_schema') {
                $this->assertSame($schema, $request['response_format']['json_schema']['schema']);
                $this->assertTrue($request['response_format']['json_schema']['strict']);
            }

            return true;
        });
    }

    public function test_reasoning_settings(): void
    {
        $this->generate('deepseek', $this->answer('Hi'), schema: false);
        $sent = Http::recorded()->last()[0]->data();

        $this->assertSame(['type' => 'disabled'], $sent['thinking']);
        $this->assertArrayNotHasKey('response_format', $sent);
        $this->assertSame('Classify the input.', $sent['messages'][0]['content']);

        $this->generate('meta', $this->answer('Hi'), schema: false);
        $this->assertSame('low', Http::recorded()->last()[0]['reasoning_effort']);
    }

    public static function answers(): array
    {
        return [
            'cut off' => [['content' => 'Hel'], 'length', 'Hel', false, 'length'],
            'filtered' => [['content' => ''], 'content_filter', '', false, 'refused'],
            'refused' => [['content' => null, 'refusal' => 'No.'], 'stop', '', false, 'refused'],
            'empty' => [['content' => "  \n"], 'stop', "  \n", false, null],
            'no message' => [[], 'stop', '', false, null],
            'parts' => [['content' => [
                ['type' => 'thinking', 'thinking' => [['type' => 'text', 'text' => 'Hmm']]],
                ['type' => 'text', 'text' => 'Hel'],
                ['type' => 'text', 'text' => 'lo'],
            ]], 'stop', 'Hello', true, null],
            'reasoning' => [['content' => "<reasoning>Two\nlines</reasoning>\nHello"], 'stop', 'Hello', true, null],
            'think' => [['content' => '<think>Hmm</think>Hello'], 'stop', 'Hello', true, null],
            'tag inside the answer' => [['content' => 'Use <think>x</think>'], 'stop', 'Use <think>x</think>', true, null],
        ];
    }

    #[DataProvider('answers')]
    public function test_answers(array $message, string $finish, string $text, bool $complete, ?string $reason): void
    {
        $result = $this->generate('mistral', [
            'choices' => [['finish_reason' => $finish, 'message' => $message]],
        ]);

        $this->assertSame([$text, $complete, $reason], [$result->text, $result->complete, $result->incompleteReason]);
    }

    public function test_microsoft_uses_the_azure_resource(): void
    {
        $result = $this->generate('microsoft', [
            'id' => 'r1',
            'status' => 'completed',
            'output' => [['type' => 'message', 'content' => [['type' => 'output_text', 'text' => 'Hello']]]],
        ], 'my-company-ai');

        $this->assertSame(['Hello', true], [$result->text, $result->complete]);

        Http::assertSent(fn (Request $request) => $request->url() === 'https://my-company-ai.openai.azure.com/openai/v1/responses'
            && $request->hasHeader('api-key', 'fake-key')
            && ! $request->hasHeader('Authorization')
            && $request['text']['format']['type'] === 'json_schema');
    }

    public function test_perplexity_searches_the_web(): void
    {
        $result = $this->generate('perplexity', [
            'id' => 'r1',
            'status' => 'completed',
            'output' => [
                ['type' => 'search_results', 'results' => []],
                ['type' => 'message', 'content' => [['type' => 'output_text', 'text' => '{"category":"sales"}']]],
            ],
            'usage' => ['input_tokens' => 100, 'output_tokens' => 20],
        ]);

        $this->assertSame(['{"category":"sales"}', true, 100, 20], [
            $result->text, $result->complete, $result->inputTokens, $result->outputTokens,
        ]);

        Http::assertSent(function (Request $request) {
            $schema = StructuredSchema::compile('{"category":"string"}');

            return $request->url() === 'https://api.perplexity.ai/v1/agent'
                && $request->hasHeader('Authorization', 'Bearer fake-key')
                && $request['tools'] === [['type' => 'web_search']]
                && $request['max_steps'] === 3
                && $request['response_format']['json_schema']['schema'] === $schema
                && str_contains($request['instructions'], json_encode($schema))
                && ! isset($request['text']);
        });
    }

    public static function badLocations(): array
    {
        $cases = [];

        foreach ([
            null, '', 'evil.com/', 'evil.com#', 'a@evil.com', 'evil.com/?', 'a.b', '-abc', 'abc-',
            "abc\n", '169.254.169.254', '../x', str_repeat('a', 65),
        ] as $location) {
            $cases['microsoft '.json_encode($location)] = ['microsoft', $location];
            $cases['aws '.json_encode($location)] = ['aws', $location];
        }

        return $cases + [
            'aws china' => ['aws', 'cn-north-1'],
            'aws resource' => ['aws', 'my-company-ai'],
            'aws new line' => ['aws', "us-east-1\n"],
        ];
    }

    #[DataProvider('badLocations')]
    public function test_a_bad_location_never_leaves_the_server(string $provider, ?string $location): void
    {
        try {
            $this->generate($provider, [], $location);
            $this->fail('It must fail.');
        } catch (ProviderRequestException $exception) {
            $this->assertSame(['rejected', 'provider_location_missing'], [$exception->outcome, $exception->errorCode]);
        }

        Http::assertNothingSent();
    }

    public function test_no_credit_is_a_refusal(): void
    {
        try {
            $this->generate('deepseek', [], status: 402);
            $this->fail('It must fail.');
        } catch (ProviderRequestException $exception) {
            $this->assertSame('rejected', $exception->outcome);
            $this->assertStringContainsString('no credit', $exception->userMessage());
        }
    }

    private function signIn(): string
    {
        $this->seed(RolePermissionSeeder::class);
        $user = User::factory()->create();
        $organization = app(OrganizationService::class)->createForUser($user, 'Company');
        $this->actingAs($user, 'api')->withHeader('X-Organization-Id', $organization->id);

        return $organization->id;
    }

    private function connect(string $provider, array $extra = [])
    {
        return $this->postJson('/api/v1/ai/credentials', [
            'provider' => $provider, 'name' => 'Key', 'api_key' => 'fake-long-key', ...$extra,
        ]);
    }

    public function test_every_provider_can_be_connected(): void
    {
        $this->signIn();
        $locations = ['microsoft' => 'my-company-ai', 'aws' => 'us-gov-west-1'];

        foreach (config('ai.providers') as $provider) {
            // Only a few keys may be added per minute.
            $this->travel(1)->minutes();

            $location = $locations[$provider] ?? null;

            $this->connect($provider, $location ? ['location' => $location] : [])
                ->assertCreated()
                ->assertJsonPath('data.location', $location);
        }
    }

    public function test_the_location_is_checked_when_connecting(): void
    {
        $this->signIn();

        $this->connect('microsoft')->assertJsonValidationErrors(['location' => 'Enter the Azure resource name.']);
        $this->connect('microsoft', ['location' => 'https://x.openai.azure.com'])
            ->assertJsonValidationErrors(['location' => 'Enter only the Azure resource name']);
        $this->connect('aws')->assertJsonValidationErrors(['location' => 'Enter the AWS region.']);
        $this->connect('aws', ['location' => 'evil.com/'])->assertJsonValidationErrors(['location' => 'such as us-east-1']);
        $this->connect('mistral', ['location' => 'us-east-1'])->assertJsonValidationErrors('location');
        $this->postJson('/api/v1/ai/credentials', ['provider' => ['aws']])->assertUnprocessable();

        $this->assertSame(0, AiCredential::count());
    }

    public function test_a_new_key_keeps_the_location(): void
    {
        $this->signIn();
        $id = $this->connect('aws', ['location' => 'eu-west-1'])->json('data.id');

        $this->putJson("/api/v1/ai/credentials/{$id}/rotate", ['api_key' => 'another-long-key', 'location' => 'evil.com/'])
            ->assertOk()->assertJsonPath('data.location', 'eu-west-1');
    }

    public function test_replacing_the_models_deletes_the_old_ones(): void
    {
        AiModel::create(['provider' => 'openai', 'model' => 'old-model', 'name' => 'Old']);
        AiModel::create(['provider' => 'mistral', 'model' => 'mistral-5-flash', 'name' => 'Mine', 'max_output_tokens' => 10]);

        $total = array_sum(array_map('count', config('ai.default_models')));

        $this->artisan('ai:models --replace')->expectsOutput("{$total} AI models added.")->assertSuccessful();

        $this->assertSame($total, AiModel::count());
        $this->assertFalse(AiModel::where('model', 'old-model')->exists());

        $model = AiModel::firstWhere('model', 'mistral-5-flash');
        $this->assertSame('Mistral 5 Flash', $model->name);
        $this->assertSame(256000, $model->max_output_tokens);
    }

    public function test_every_provider_has_default_models(): void
    {
        $this->assertEqualsCanonicalizing(config('ai.providers'), array_keys(config('ai.default_models')));

        foreach (config('ai.default_models') as $models) {
            foreach ($models as $model => $values) {
                $this->assertCount(6, $values);
                $this->assertMatchesRegularExpression(config('ai.model_pattern'), $model);
                $this->assertGreaterThanOrEqual(256, $values[2]);
                $this->assertNotEmpty($values[5]);
                $this->assertLessThanOrEqual(80, strlen($values[5]));
            }
        }
    }

    public function test_the_model_list_has_descriptions(): void
    {
        $this->signIn();
        AiModel::create(['provider' => 'mistral', 'model' => 'mistral-5-flash', 'name' => 'B']);
        AiModel::create(['provider' => 'mistral', 'model' => 'my.own-model', 'name' => 'C']);

        $this->getJson('/api/v1/ai/models')->assertOk()
            ->assertJsonPath('data.0.description', config('ai.default_models.mistral')['mistral-5-flash'][5])
            ->assertJsonPath('data.1.description', null);
    }

    public function test_default_models_are_added_once_and_usable(): void
    {
        $organization = $this->signIn();
        AiModel::create(['provider' => 'mistral', 'model' => 'mistral-5-flash', 'name' => 'Mine', 'enabled' => false]);
        $total = array_sum(array_map('count', config('ai.default_models')));

        $this->artisan('ai:models')->expectsOutput(($total - 1).' AI models added.')->assertSuccessful();
        $this->artisan('ai:models')->expectsOutput('0 AI models added.')->assertSuccessful();

        $mine = AiModel::firstWhere('model', 'mistral-5-flash');
        $this->assertSame('Mine', $mine->name);
        $this->assertFalse((bool) $mine->enabled);

        $locations = ['microsoft' => 'my-company-ai', 'aws' => 'us-east-1'];

        foreach (AiModel::where('enabled', true)->get() as $model) {
            $this->assertNotNull($model->input_price_micros_per_million);
            $this->assertNotNull($model->output_price_micros_per_million);

            $credential = AiCredential::create([
                'organization_id' => $organization,
                'created_by' => auth('api')->id(),
                'provider' => $model->provider,
                'name' => 'Key',
                'api_key' => 'fake-long-key',
                'location' => $locations[$model->provider] ?? null,
            ]);

            $resources = AiNodeConfiguration::resolveResources([
                'provider' => $model->provider,
                'model' => $model->model,
                'credential_id' => $credential->id,
                'prompt' => 'Hi',
                'voice_id' => 'abc123DEF456',
            ], $organization);

            $this->assertTrue($resources['model']->is($model));
        }
    }

    public function test_model_names(): void
    {
        $this->artisan('ai:model', ['provider' => 'aws', 'model' => 'openai.gpt-oss-120b-1:0'])->assertSuccessful();

        foreach (['a//b', '/a', 'a/', 'a b', 'a?b', "a\n"] as $model) {
            try {
                AiNodeConfiguration::parse([
                    'provider' => 'nvidia', 'model' => $model, 'prompt' => 'Hi',
                    'credential_id' => '0190a5a0-0000-7000-8000-000000000000',
                ]);
                $this->fail("{$model} must be refused.");
            } catch (ValidationException $exception) {
                $this->assertSame(['model'], array_keys($exception->errors()));
            }
        }
    }
}
