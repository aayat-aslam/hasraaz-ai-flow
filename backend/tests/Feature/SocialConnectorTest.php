<?php

namespace Tests\Feature;

use App\Models\ConnectorCall;
use App\Models\IntegrationConnection;
use App\Services\Connectors\ConnectionService;
use App\Services\Connectors\Http\ConnectorRequest;
use App\Services\Connectors\Http\ConnectorResponse;
use App\Services\Connectors\Http\ConnectorTransport;
use App\Services\Connectors\OAuth\OAuthFlow;
use App\Services\Execution\ExecutionEngine;
use App\Services\Execution\NodeRegistry;
use App\Services\Workflow\WorkflowService;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\DataProvider;

class SocialConnectorTest extends AutomationTestCase
{
    /** @var list<ConnectorRequest> */
    private array $sent = [];

    /**
     * Gives these answers, one for each request.
     */
    private function answers(ConnectorResponse ...$answers): void
    {
        $this->mock(ConnectorTransport::class, function (MockInterface $mock) use ($answers) {
            $mock->shouldReceive('send')->andReturnUsing(function (ConnectorRequest $request) use (&$answers) {
                $this->sent[] = $request;

                return count($answers) > 1 ? array_shift($answers) : $answers[0];
            });
        });
    }

    /**
     * Publish and run it. The queue is "sync", so the run is done on return.
     */
    private function runAction(string $action, array $secrets, array $input, ConnectorResponse ...$answers): array
    {
        $this->answers(...$answers);
        $this->app->forgetInstance(NodeRegistry::class);

        [$user, $organization, $workflow] = $this->publishedWorkflow('manual', [[
            'id' => 'post',
            'type' => 'connector',
            'position' => ['x' => 200, 'y' => 0],
            'data' => [],
        ]]);

        $connection = IntegrationConnection::create([
            'organization_id' => $organization->id,
            'created_by' => $user->id,
            'provider' => explode('.', $action)[0],
            'name' => 'Ours',
            'status' => 'active',
            'secrets' => $secrets + ['token' => 'test-token-0123456789'],
            'settings' => [],
            'scopes' => [],
        ]);

        $definition = $workflow->draft_definition;
        $definition['nodes'][1]['data'] = [
            'label' => 'Post',
            'connector_action' => $action,
            'connection_id' => $connection->id,
            'parameters_json' => '{}',
        ];
        $workflow->update(['draft_definition' => $definition]);
        app(WorkflowService::class)->publish($workflow, $user->id, $workflow->revision);

        $execution = app(ExecutionEngine::class)
            ->start($workflow->fresh(), $user, $input, (string) Str::uuid())['execution'];

        return [$execution->nodes()->where('node_key', 'post')->firstOrFail(), ConnectorCall::sole()];
    }

    private function instagram(ConnectorResponse ...$answers): array
    {
        Sleep::fake(syncWithCarbon: true);

        return $this->runAction(
            'instagram.create_post',
            ['account_id' => '17841405822304914'],
            ['image_url' => 'https://example.com/a.jpg'],
            ...$answers
        );
    }

    public function test_instagram_post_waits_for_the_picture_and_is_published_once(): void
    {
        [$node, $call] = $this->instagram(
            new ConnectorResponse(200, '{"id":"555"}'),
            new ConnectorResponse(200, '{"status_code":"IN_PROGRESS"}'),
            new ConnectorResponse(200, '{"status_code":"FINISHED"}'),
            new ConnectorResponse(200, '{"id":"777"}')
        );

        $this->assertSame('succeeded', $node->status);
        $this->assertSame(['id' => '777', 'success' => true], $node->output_data['value']);
        $this->assertSame('completed', $call->status);
        $this->assertSame(
            ['media', '555', '555', 'media_publish'],
            array_map(fn ($request) => basename(parse_url($request->url, PHP_URL_PATH)), $this->sent)
        );
        Sleep::assertSleptTimes(1);
    }

    public function test_instagram_picture_that_is_never_ready_is_not_published(): void
    {
        [$node, $call] = $this->instagram(
            new ConnectorResponse(200, '{"id":"555"}'),
            new ConnectorResponse(200, '{"status_code":"IN_PROGRESS"}')
        );

        $this->assertSame('The service took too long to prepare this, so nothing was posted.', $node->error_message);
        $this->assertSame('failed', $call->status);
        $this->assertStringNotContainsString('media_publish', end($this->sent)->url);
    }

    public function test_error_code_is_shown_without_the_text_of_the_service(): void
    {
        [$node, $call] = $this->instagram(
            new ConnectorResponse(200, '{"id":"555"}'),
            new ConnectorResponse(400, '{"error":{"message":"secret text","code":190}}')
        );

        $this->assertSame('Instagram returned status 400 with error code 190.', $node->error_message);
        $this->assertSame('failed', $call->status);
    }

    public function test_linkedin_post_is_written_by_the_owner_of_the_token(): void
    {
        [$node] = $this->runAction(
            'linkedin.create_post',
            [],
            ['text' => 'Hi'],
            new ConnectorResponse(200, '{"sub":"abc"}'),
            new ConnectorResponse(201, '')
        );

        $this->assertSame('succeeded', $node->status);
        $this->assertSame('urn:li:person:abc', json_decode($this->sent[1]->body, true)['author']);
    }

    public function test_salesforce_lead_is_created_with_a_fresh_token(): void
    {
        [$node, $call] = $this->runAction(
            'salesforce.create_lead',
            ['site' => 'my-team.my.salesforce.com', 'client_id' => 'client-id-0123456789', 'client_secret' => 'client-secret-0123456789'],
            ['lastname' => 'Rao', 'company' => 'Example'],
            new ConnectorResponse(200, '{"access_token":"short-lived"}'),
            new ConnectorResponse(201, '{"id":"00Q1","success":true}')
        );

        $this->assertSame('succeeded', $node->status);
        $this->assertSame(['id' => '00Q1', 'success' => true], $node->output_data['value']);
        $this->assertSame('completed', $call->status);
        $this->assertCount(2, $this->sent);
        $this->assertStringNotContainsString('short-lived', json_encode([$node, $call]));
    }

    public function test_wrong_client_secret_stops_before_the_work(): void
    {
        [$node, $call] = $this->runAction(
            'zendesk.create_ticket',
            ['site' => 'my-team.zendesk.com', 'client_id' => 'ai_flow', 'client_secret' => 'client-secret-0123456789'],
            ['title' => 'Late', 'text' => 'Where is it?'],
            new ConnectorResponse(401, '{"error":"invalid_client"}')
        );

        $this->assertSame('failed', $node->status);
        $this->assertSame('failed', $call->status);
        $this->assertCount(1, $this->sent);
    }

    #[DataProvider('businessApps')]
    public function test_sign_in_with_business_app(string $provider, string $asked, ?string $granted, bool $basic): void
    {
        [$user, $organization] = $this->publishedWorkflow();

        config([
            "connectors.providers.{$provider}.client_id" => 'client',
            "connectors.providers.{$provider}.client_secret" => 'secret',
        ]);
        $this->answers(new ConnectorResponse(200, json_encode(array_filter([
            'token_type' => 'bearer',
            'access_token' => 'access',
            'refresh_token' => 'refresh',
            'expires_in' => 3600,
            'scope' => $granted,
        ]))));

        $start = app(OAuthFlow::class)->start($user, $organization->id, $provider, 'Ours');
        parse_str(parse_url($start['authorization_url'], PHP_URL_QUERY), $query);
        $this->assertSame($asked, $query['scope']);
        $this->assertSame($provider === 'zoho_projects' ? 'offline' : null, $query['access_type'] ?? null);
        $this->assertSame(
            in_array($provider, ['canva', 'powerbi'], true) ? 'S256' : null,
            $query['code_challenge_method'] ?? null
        );

        $finish = fn (array $data = []) => $this->actingAs($user, 'api')->postJson(
            "/api/v1/integrations/oauth/{$provider}/finish",
            $data + ['state' => $start['state'], 'browser_proof' => $start['browser_proof'], 'code' => 'code'],
            ['X-Organization-Id' => $organization->id]
        );

        if ($provider === 'quickbooks') {
            // Asking for the company again must not use up the attempt.
            $finish()->assertJsonValidationErrors('realm_id');
            $finish(['realm_id' => '1/../2'])->assertJsonValidationErrors('realm_id');
        }

        $id = $finish($provider === 'quickbooks' ? ['realm_id' => '9130347'] : [])->assertCreated()->json('data.id');
        $connection = IntegrationConnection::find($id);
        $this->assertSame($provider === 'quickbooks' ? ['realm_id' => '9130347'] : [], $connection->settings);
        $this->assertSame(
            $basic,
            in_array('Authorization: Basic '.base64_encode('client:secret'), $this->sent[0]->headers, true)
        );

        // An expired token is renewed, and the company is kept.
        $connection->update(['expires_at' => now()->subMinute()]);
        $ready = app(ConnectionService::class)->ready($id, $organization->id);
        $this->assertStringContainsString('grant_type=refresh_token', $this->sent[1]->body);
        $this->assertSame($connection->settings, $ready->settings);
    }

    /**
     * The scope that is asked for, the granted one, and if the secret is sent
     * in a header.
     */
    public static function businessApps(): array
    {
        $power = 'https://analysis.windows.net/powerbi/api/Dataset.ReadWrite.All';

        return [
            ['canva', 'design:content:write', 'design:content:write', true],
            ['powerbi', "{$power} offline_access", 'Dataset.ReadWrite.All', false],
            ['quickbooks', 'com.intuit.quickbooks.accounting', null, true],
            ['zoho_projects', 'ZohoProjects.tasks.CREATE', null, false],
        ];
    }

    public function test_sign_in_with_x_and_google_apps(): void
    {
        [$user, $organization] = $this->publishedWorkflow();

        foreach ([
            'x' => ['tweet.read tweet.write users.read', 'tweet.read tweet.write users.read offline.access'],
            'google_drive' => ['https://www.googleapis.com/auth/drive.file', 'https://www.googleapis.com/auth/drive.file'],
            'google_calendar' => ['https://www.googleapis.com/auth/calendar.events', 'https://www.googleapis.com/auth/calendar.events'],
        ] as $provider => [$granted, $asked]) {
            config([
                "connectors.providers.{$provider}.client_id" => 'client',
                "connectors.providers.{$provider}.client_secret" => 'secret',
            ]);
            $this->sent = [];
            $this->answers(new ConnectorResponse(200, json_encode([
                'token_type' => 'bearer',
                'access_token' => 'access',
                'refresh_token' => 'refresh',
                'expires_in' => 7200,
                'scope' => $granted,
            ])));

            $start = app(OAuthFlow::class)->start($user, $organization->id, $provider, 'Ours');
            parse_str(parse_url($start['authorization_url'], PHP_URL_QUERY), $query);

            $this->assertSame($asked, $query['scope']);
            $this->assertSame('S256', $query['code_challenge_method']);
            $this->assertSame($provider === 'x' ? null : 'offline', $query['access_type'] ?? null);
            $this->assertStringEndsWith("/integrations/oauth/callback/{$provider}", $query['redirect_uri']);

            $connection = app(OAuthFlow::class)->finish(
                $user, $organization->id, $provider, $start['state'], $start['browser_proof'], 'code'
            );
            $this->assertSame('active', $connection->status);

            // X wants the secret in a header, Google in the form.
            $basic = in_array('Authorization: Basic '.base64_encode('client:secret'), $this->sent[0]->headers, true);
            $this->assertSame($provider === 'x', $basic);
            $this->assertSame($provider !== 'x', str_contains($this->sent[0]->body, 'client_secret'));

            // An expired token is renewed.
            $connection->update(['expires_at' => now()->subMinute()]);
            app(ConnectionService::class)->ready($connection->id, $organization->id);
            $this->assertStringContainsString('grant_type=refresh_token', $this->sent[1]->body);
        }
    }
}
