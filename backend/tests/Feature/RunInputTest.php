<?php

namespace Tests\Feature;

use App\Models\AiCredential;
use App\Models\AiModel;
use App\Models\Organization;
use App\Models\User;
use App\Models\Workflow;
use App\Models\WorkflowExecution;
use App\Services\AI\AiProviderRegistry;
use App\Services\AI\DTO\AiRequest;
use App\Services\Automation\NodeConfiguration;
use App\Services\Execution\RunFiles;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;

/** The form of a manual run: its fields, and images given to AI nodes. */
class RunInputTest extends AutomationTestCase
{
    private const CREDENTIAL = '3f1d3c52-9d5c-4e0e-8a55-0d7c0f6f2a11';

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake();
        Http::preventStrayRequests();
    }

    #[DataProvider('fields')]
    public function test_input_fields_are_checked(
        mixed $fields,
        ?string $message,
        string $mode = 'manual'
    ): void {
        $node = ['type' => 'trigger', 'data' => [
            'label' => 'Start',
            'mode' => $mode,
            'input_fields' => is_array($fields) ? json_encode($fields) : $fields,
        ]];

        if ($message) {
            $this->expectException(ValidationException::class);
            $this->expectExceptionMessage($message);
        } else {
            $this->expectNotToPerformAssertions();
        }

        NodeConfiguration::validate($node);
    }

    public static function fields(): array
    {
        $text = ['name' => 'text', 'type' => 'text'];

        return [
            'none' => [null, null],
            'good' => [[$text, ['name' => 'photo', 'type' => 'image', 'required' => true]], null],
            'choice' => [[['name' => 'a', 'type' => 'choice', 'options' => 'x, y']], null],
            'broken' => ['{', 'Invalid input fields.'],
            'not a list' => [['a' => $text], 'Invalid input fields.'],
            'not fields' => [['x'], 'Give every input field a name'],
            'no name' => [[['name' => '', 'type' => 'text']], '"Start": Give every input field a name'],
            'same name' => [[$text, $text], 'Two input fields have the name text.'],
            'unknown type' => [[['name' => 'a', 'type' => 'x']], 'Choose a type'],
            'no choices' => [[['name' => 'a', 'type' => 'choice', 'options' => ' , ']], 'Enter the choices'],
            'too many' => [array_fill(0, 21, $text), 'at most 20'],
            'not used by a webhook' => ['{', null, 'webhook'],
        ];
    }

    public function test_an_image_is_saved_for_a_run(): void
    {
        [$user, $organization, $workflow] = $this->publishedWorkflow();

        $image = $this->upload($user, $organization, $workflow)
            ->assertCreated()
            ->assertJsonPath('data.name', 'cat.png')
            ->assertJsonPath('data.type', 'image/png')
            ->json('data');

        Storage::assertExists("run-files/{$organization->id}/{$image['file']}");
    }

    public function test_only_small_images_of_members_are_accepted(): void
    {
        [$user, $organization, $workflow] = $this->publishedWorkflow();

        $this->upload($user, $organization, $workflow, UploadedFile::fake()->create('a.pdf', 5, 'application/pdf'))
            ->assertJsonValidationErrors('image');

        $this->upload($user, $organization, $workflow, UploadedFile::fake()->image('a.png')->size(2049))
            ->assertJsonValidationErrors(['image' => 'larger than 2 MB']);

        [$other, $otherOrganization] = $this->publishedWorkflow();

        $this->upload($other, $otherOrganization, $workflow)->assertNotFound();

        $this->assertSame([], Storage::allFiles());
    }

    public function test_an_ai_node_sees_the_image(): void
    {
        [$user, $organization, $workflow] = $this->aiWorkflow();

        $image = $this->upload($user, $organization, $workflow)->json('data');

        $this->fakeGemini();

        $execution = $this->startRun($user, $organization, $workflow, ['photo' => $image, 'text' => 'Hi']);

        $this->assertSame('succeeded', $execution->status);

        // The reference stays in the input, not the image itself.
        $this->assertEquals($image, $execution->input_data['photo']);

        $data = base64_encode(Storage::get("run-files/{$organization->id}/{$image['file']}"));

        Http::assertSent(function (Request $request) use ($data) {
            $parts = $request['contents'][0]['parts'];

            return $parts[0] === ['inlineData' => ['mimeType' => 'image/png', 'data' => $data]]
                && json_decode($parts[1]['text'], true) == ['photo' => 'Attached image 1', 'text' => 'Hi'];
        });

        $this->assertGreaterThan(5000, DB::table('billing_ai_reservations')->value('reserved_tokens'));
    }

    public function test_an_image_of_another_organization_is_not_read(): void
    {
        [$other, $otherOrganization, $otherWorkflow] = $this->publishedWorkflow();
        $image = $this->upload($other, $otherOrganization, $otherWorkflow)->json('data');

        [$user, $organization, $workflow] = $this->aiWorkflow();

        $execution = $this->startRun($user, $organization, $workflow, ['photo' => $image]);

        $this->assertSame('failed', $execution->status);
        $this->assertStringContainsString('no longer available', $execution->nodes()->where('node_key', 'ai')->value('error_message'));
        Http::assertNothingSent();
    }

    public function test_other_paths_are_never_read(): void
    {
        $input = ['a' => ['file' => '../../.env'], 'b' => ['file' => 'x.jpg']];

        $this->assertSame([$input, []], RunFiles::extract($input, 'org'));
    }

    public function test_old_images_are_deleted(): void
    {
        Storage::put('run-files/a/old.jpg', 'x');
        Storage::put('avatars/old.jpg', 'x');
        $this->travel(RunFiles::KEEP_DAYS - 1)->days();

        RunFiles::deleteOld();
        Storage::assertExists('run-files/a/old.jpg');

        $this->travel(2)->days();
        RunFiles::deleteOld();

        Storage::assertMissing('run-files/a/old.jpg');
        Storage::assertExists('avatars/old.jpg');
    }

    #[DataProvider('providers')]
    public function test_each_provider_gets_the_image(string $provider, string $path, array $expected): void
    {
        Http::fake(['*' => Http::response([])]);

        app(AiProviderRegistry::class)->resolve($provider)->generate(new AiRequest(
            model: 'm',
            instructions: 'Describe.',
            input: '{}',
            maxOutputTokens: 100,
            images: [['type' => 'image/png', 'data' => 'QUJD']]
        ), 'fake-key');

        Http::assertSent(fn (Request $request) => data_get($request->data(), $path) === $expected);
    }

    public static function providers(): array
    {
        return [
            'openai' => ['openai', 'input.0.content', [
                ['type' => 'input_image', 'image_url' => 'data:image/png;base64,QUJD'],
                ['type' => 'input_text', 'text' => '{}'],
            ]],
            'anthropic' => ['anthropic', 'messages.0.content', [
                ['type' => 'image', 'source' => ['type' => 'base64', 'media_type' => 'image/png', 'data' => 'QUJD']],
                ['type' => 'text', 'text' => '{}'],
            ]],
            'gemini' => ['gemini', 'contents.0.parts', [
                ['inlineData' => ['mimeType' => 'image/png', 'data' => 'QUJD']],
                ['text' => '{}'],
            ]],
        ];
    }

    private function upload(
        User $user,
        Organization $organization,
        Workflow $workflow,
        ?UploadedFile $file = null
    ): TestResponse {
        return $this->actingAs($user, 'api')->post(
            "/api/v1/workflows/{$workflow->id}/files",
            ['image' => $file ?? UploadedFile::fake()->image('cat.png', 20, 20)],
            ['X-Organization-Id' => $organization->id, 'Accept' => 'application/json']
        );
    }

    private function startRun(
        User $user,
        Organization $organization,
        Workflow $workflow,
        array $input
    ): WorkflowExecution {
        $id = $this->actingAs($user, 'api')->postJson(
            "/api/v1/workflows/{$workflow->id}/executions",
            ['input' => $input],
            ['X-Organization-Id' => $organization->id, 'Idempotency-Key' => (string) Str::uuid()]
        )->assertAccepted()->json('data.id');

        return WorkflowExecution::findOrFail($id);
    }

    private function aiWorkflow(): array
    {
        $result = $this->publishedWorkflow('manual', [[
            'id' => 'ai',
            'type' => 'ai',
            'position' => ['x' => 200, 'y' => 0],
            'data' => [
                'label' => 'Describe',
                'provider' => 'gemini',
                'model' => 'test-model',
                'prompt' => 'Describe the image',
                'credential_id' => self::CREDENTIAL,
            ],
        ]]);

        (new AiCredential)->forceFill([
            'id' => self::CREDENTIAL,
            'organization_id' => $result[1]->id,
            'created_by' => $result[0]->id,
            'provider' => 'gemini',
            'name' => 'Test',
            'api_key' => 'fake-key',
        ])->save();

        AiModel::create([
            'provider' => 'gemini',
            'model' => 'test-model',
            'name' => 'Test Model',
            'enabled' => true,
            'max_output_tokens' => 512,
            'input_price_micros_per_million' => 300000,
            'output_price_micros_per_million' => 2500000,
        ]);

        return $result;
    }

    private function fakeGemini(): void
    {
        Http::fake(['https://generativelanguage.googleapis.com/*' => Http::response([
            'candidates' => [['finishReason' => 'STOP', 'content' => ['parts' => [['text' => 'A cat.']]]]],
            'usageMetadata' => ['promptTokenCount' => 300, 'totalTokenCount' => 320],
        ])]);
    }
}
