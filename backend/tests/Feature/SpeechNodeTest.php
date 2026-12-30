<?php

namespace Tests\Feature;

use App\Models\AiCall;
use App\Models\AiCredential;
use App\Models\AiModel;
use App\Models\Organization;
use App\Models\User;
use App\Models\Workflow;
use App\Models\WorkflowExecution;
use App\Services\Execution\RunFiles;
use App\Services\OrganizationService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class SpeechNodeTest extends TestCase
{
    use RefreshDatabase;

    private const VOICE = 'abc123DEF456ghi789JK';

    private User $user;

    private Organization $organization;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
        Http::preventStrayRequests();
        Storage::fake();

        [$this->user, $this->organization] = $this->owner('Main');

        AiModel::create([
            'provider' => 'elevenlabs', 'model' => 'eleven_v4', 'name' => 'Eleven v4',
            'max_output_tokens' => 4096,
            'input_price_micros_per_million' => 80000000,
            'output_price_micros_per_million' => 0,
        ]);
    }

    private function owner(string $name): array
    {
        $user = User::factory()->create();

        return [$user, app(OrganizationService::class)->createForUser($user, $name)];
    }

    private function send(string $method, string $path, array $data = [], ?User $user = null, ?Organization $organization = null): TestResponse
    {
        return $this->actingAs($user ?? $this->user, 'api')->json($method, "/api/v1/{$path}", $data, [
            'X-Organization-Id' => ($organization ?? $this->organization)->id,
            'Idempotency-Key' => (string) Str::uuid(),
        ]);
    }

    private function publish(array $data = []): array
    {
        $credential = AiCredential::create([
            'organization_id' => $this->organization->id, 'created_by' => $this->user->id,
            'provider' => 'elevenlabs', 'name' => 'Voice '.Str::random(5), 'api_key' => 'fake-long-key',
        ]);

        $node = fn (string $id, string $type, array $data = []) => [
            'id' => $id, 'type' => $type, 'position' => ['x' => 0, 'y' => 0], 'data' => ['label' => $id] + $data,
        ];

        $workflow = Workflow::create([
            'organization_id' => $this->organization->id,
            'created_by' => $this->user->id,
            'name' => 'Speech '.Str::random(5),
            'status' => 'draft',
            'revision' => 0,
            'draft_definition' => [
                'nodes' => [
                    $node('start', 'trigger', ['mode' => 'manual']),
                    $node('speak', 'ai', $data + [
                        'provider' => 'elevenlabs',
                        'model' => 'eleven_v4',
                        'credential_id' => $credential->id,
                        'voice_id' => self::VOICE,
                        // Left from another provider.
                        'prompt' => '',
                        'response_format' => 'json',
                        'schema_fields' => '',
                    ]),
                    $node('end', 'output'),
                ],
                'edges' => [
                    ['id' => 'e1', 'source' => 'start', 'target' => 'speak'],
                    ['id' => 'e2', 'source' => 'speak', 'target' => 'end'],
                ],
                'settings' => [],
            ],
        ]);

        return [$workflow, $this->send('POST', "workflows/{$workflow->id}/publish", ['revision' => 0])];
    }

    private function speak(array $input): WorkflowExecution
    {
        [$workflow, $response] = $this->publish();
        $response->assertCreated();

        return WorkflowExecution::findOrFail(
            $this->send('POST', "workflows/{$workflow->id}/executions", ['input' => $input])
                ->assertAccepted()->json('data.id')
        );
    }

    public function test_a_text_becomes_an_audio_file(): void
    {
        Http::fake(['*' => Http::response(['audio_base64' => base64_encode('MP3 DATA')])]);

        $execution = $this->speak(['text' => 'नमस्ते!']);

        $this->assertSame('succeeded', $execution->status, (string) $execution->error_message);

        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request) => $request->url() === 'https://api.elevenlabs.io/v1/text-to-speech/'.self::VOICE.'/with-timestamps?output_format=mp3_44100_128'
            && $request->hasHeader('xi-api-key', 'fake-long-key')
            && $request->data() === ['text' => 'नमस्ते!', 'model_id' => 'eleven_v4']);

        // Characters, not bytes: 7 at 80 dollars per million.
        $call = AiCall::sole();
        $this->assertSame([7, 0, 560], [$call->input_tokens, $call->output_tokens, $call->estimated_cost_micros]);
        $this->assertSame('settled', DB::table('billing_ai_reservations')->value('status'));

        $result = $execution->nodes()->where('node_key', 'end')->sole()->output_data['value'];
        $this->assertSame('audio/mpeg', $result['type']);

        $response = $this->send('GET', "executions/{$execution->id}/audio/{$result['file']}")
            ->assertOk()->assertHeader('Content-Type', 'audio/mpeg');
        $this->assertSame('MP3 DATA', $response->streamedContent());

        // Another organization can't get it, also not through its own run.
        [$other, $otherOrganization] = $this->owner('Other');
        $this->send('GET', "executions/{$execution->id}/audio/{$result['file']}", user: $other, organization: $otherOrganization)
            ->assertNotFound();

        foreach (['..%2F..%2F.env', str_repeat('a', 40).'.mp3', 'x.jpg'] as $file) {
            $this->send('GET', "executions/{$execution->id}/audio/{$file}")->assertNotFound();
        }

        $this->travel(RunFiles::KEEP_DAYS + 1)->days();
        RunFiles::deleteOld();
        Storage::assertMissing("run-files/{$this->organization->id}/{$result['file']}");
    }

    public static function inputs(): array
    {
        return [
            'one field' => [['summary' => 'Hello'], 'Hello'],
            'the text field of several' => [['id' => 5, 'text' => ' Hello '], 'Hello'],
            'several fields' => [['a' => 'x', 'b' => 'y'], null],
            'empty' => [['text' => '  '], null],
            'too long' => [['text' => str_repeat('a', 5001)], null],
        ];
    }

    #[DataProvider('inputs')]
    public function test_the_text_to_read(array $input, ?string $text): void
    {
        Http::fake(['*' => Http::response(['audio_base64' => base64_encode('x')])]);

        $execution = $this->speak($input);

        if ($text !== null) {
            Http::assertSent(fn (Request $request) => $request['text'] === $text);

            return;
        }

        $this->assertSame('failed', $execution->status);
        $this->assertStringContainsString('to read aloud', $execution->error_message);
        Http::assertNothingSent();
    }

    public static function failures(): array
    {
        return [
            'unknown voice' => [404, [], 'Check the voice ID'],
            'bad key' => [401, [], 'rejected the API key'],
            'no audio' => [200, [], 'empty'],
            'broken audio' => [200, ['audio_base64' => '***'], 'empty'],
        ];
    }

    #[DataProvider('failures')]
    public function test_failures(int $status, array $body, string $message): void
    {
        Http::fake(['*' => Http::response($body, $status)]);

        $this->assertStringContainsString($message, (string) $this->speak(['text' => 'Hi'])->error_message);
        $this->assertSame([], Storage::allFiles());
    }

    public function test_publishing_needs_a_voice(): void
    {
        foreach (['', 'short', 'abc123DEF456/../x'] as $voice) {
            $this->publish(['voice_id' => $voice])[1]->assertUnprocessable();
        }
    }
}
