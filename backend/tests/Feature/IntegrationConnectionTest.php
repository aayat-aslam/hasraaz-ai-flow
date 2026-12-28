<?php

namespace Tests\Feature;

use App\Models\IntegrationConnection;
use App\Services\Connectors\ConnectionService;
use App\Services\Connectors\ConnectorConfiguration;
use App\Services\Connectors\Http\ConnectorResponse;
use App\Services\Connectors\Http\ConnectorTransport;
use Illuminate\Validation\ValidationException;
use Mockery;

class IntegrationConnectionTest extends AutomationTestCase
{
    public function test_http_credentials_are_encrypted(): void
    {
        [$user, $organization] =
            $this->publishedWorkflow();

        config([

            'automation.http.allowed_hosts' => [
                'api.example.com',
            ],
        ]);

        $connection = app(
            ConnectionService::class
        )->createManual(

            $user,

            $organization->id,

            'http',

            'Company API',

            [

                'url' => 'https://api.example.com/orders',

                'method' => 'POST',

                'auth_type' => 'bearer',

                'token' => 'private-api-token',
            ]
        );

        $this->assertSame(

            'private-api-token',

            $connection->secrets['token']
        );

        $this->assertStringNotContainsString(

            'private-api-token',

            $connection->getRawOriginal('secrets')
        );

        $this->assertArrayNotHasKey(

            'secrets',

            $connection->toArray()
        );
    }

    public function test_disconnection_erases_local_secrets(): void
    {
        [$user, $organization] =
            $this->publishedWorkflow();

        $connection = IntegrationConnection::create([

            'organization_id' => $organization->id,

            'created_by' => $user->id,

            'provider' => 'gmail',

            'name' => 'Gmail test',

            'status' => 'active',

            'scopes' => [],

            'settings' => [],

            'secrets' => [
                'access_token' => 'test-token',
            ],
        ]);

        app(ConnectionService::class)->disconnect(

            $user,

            $organization->id,

            $connection->id
        );

        $this->assertSame(

            'disconnected',

            $connection->fresh()->status
        );

        $this->assertNull(

            $connection->fresh()->secrets
        );
    }

    public function test_cross_tenant_connector_reference_is_rejected(): void
    {
        [$owner, $organization] =
            $this->publishedWorkflow();

        [, $otherOrganization] =
            $this->publishedWorkflow();

        $connection = IntegrationConnection::create([

            'organization_id' => $organization->id,

            'created_by' => $owner->id,

            'provider' => 'slack',

            'name' => 'Slack test',

            'status' => 'active',

            'settings' => [],

            'scopes' => ['chat:write'],

            'secrets' => [
                'access_token' => 'test-token',
            ],
        ]);

        $this->expectException(
            ValidationException::class
        );

        ConnectorConfiguration::resolve(

            [

                'type' => 'connector',

                'data' => [

                    'connector_action' => 'slack.send_message',

                    'connection_id' => $connection->id,

                    'parameters_json' => '{"channel_id":"C0123456789"}',
                ],
            ],

            $otherOrganization->id
        );
    }

    public function test_expired_slack_token_is_rotated(): void
    {
        [$user, $organization] =
            $this->publishedWorkflow();

        config([

            'connectors.providers.slack.client_id' => 'test-client',

            'connectors.providers.slack.client_secret' => 'test-secret',
        ]);

        $connection = IntegrationConnection::create([

            'organization_id' => $organization->id,

            'created_by' => $user->id,

            'provider' => 'slack',

            'name' => 'Slack connection',

            'status' => 'active',

            'settings' => [],

            'scopes' => ['chat:write'],

            'expires_at' => now()->subMinute(),

            'credential_version' => 1,

            'secrets' => [

                'access_token' => 'old-access-token',

                'refresh_token' => 'old-refresh-token',
            ],
        ]);

        $transport = Mockery::mock(
            ConnectorTransport::class
        );

        $transport->shouldReceive('send')

            ->once()

            ->andReturn(

                new ConnectorResponse(

                    200,

                    json_encode([

                        'ok' => true,

                        'token_type' => 'bot',

                        'access_token' => 'new-access-token',

                        'refresh_token' => 'new-refresh-token',

                        'scope' => 'chat:write',

                        'expires_in' => 3600,
                    ])
                )
            );

        $this->app->instance(

            ConnectorTransport::class,

            $transport
        );

        $service = app(ConnectionService::class);

        $refreshed = $service->ready(

            $connection->id,

            $organization->id
        );

        $this->assertSame(

            'new-access-token',

            $refreshed->secrets['access_token']
        );

        $this->assertSame(

            'new-refresh-token',

            $refreshed->secrets['refresh_token']
        );

        $this->assertSame(

            2,

            $refreshed->credential_version
        );

        // A second request uses the newly stored valid token.
        $service->ready(

            $connection->id,

            $organization->id
        );
    }
}
