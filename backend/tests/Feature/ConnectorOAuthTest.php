<?php

namespace Tests\Feature;

use App\Models\OAuthAttempt;
use App\Services\Connectors\Http\ConnectorResponse;
use App\Services\Connectors\Http\ConnectorTransport;
use App\Services\Connectors\OAuth\OAuthFlow;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Mockery;

class ConnectorOAuthTest extends AutomationTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([

            'connectors.providers.google_sheets.client_id' => 'test-client-id',

            'connectors.providers.google_sheets.client_secret' => 'test-client-secret',
        ]);
    }

    public function test_oauth_attempt_stores_hashed_state(): void
    {
        [$user, $organization] =
            $this->publishedWorkflow();

        $result = app(OAuthFlow::class)->start(

            $user,

            $organization->id,

            'google_sheets',

            'Google test'
        );

        $attempt = OAuthAttempt::query()->firstOrFail();

        $this->assertSame(

            hash('sha256', $result['state']),

            $attempt->state_hash
        );

        $this->assertNotSame(

            $result['state'],

            $attempt->state_hash
        );

        $this->assertStringContainsString(

            'code_challenge_method=S256',

            $result['authorization_url']
        );

        $this->assertStringNotContainsString(

            'test-client-secret',

            $result['authorization_url']
        );
    }

    public function test_oauth_exchange_creates_encrypted_connection(): void
    {
        [$user, $organization] =
            $this->publishedWorkflow();

        $transport = Mockery::mock(
            ConnectorTransport::class
        );

        $transport->shouldReceive('send')

            ->once()

            ->andReturn(

                new ConnectorResponse(

                    200,

                    json_encode([

                        'access_token' => 'test-access-token',

                        'refresh_token' => 'test-refresh-token',

                        'token_type' => 'Bearer',

                        'expires_in' => 3600,

                        'scope' => 'https://www.googleapis.com/auth/spreadsheets',
                    ])
                )
            );

        $this->app->instance(

            ConnectorTransport::class,

            $transport
        );

        $flow = app(OAuthFlow::class);

        $attempt = $flow->start(

            $user,

            $organization->id,

            'google_sheets',

            'Google connection'
        );

        $connection = $flow->finish(

            $user,

            $organization->id,

            'google_sheets',

            $attempt['state'],

            $attempt['browser_proof'],

            'test-authorization-code'
        );

        $this->assertSame(

            'test-access-token',

            $connection->secrets['access_token']
        );

        $raw = DB::table('integration_connections')

            ->where('id', $connection->id)

            ->value('secrets');

        $this->assertStringNotContainsString(

            'test-access-token',

            $raw
        );

        $this->assertArrayNotHasKey(

            'secrets',

            $connection->toArray()
        );

        $this->assertNotNull(

            OAuthAttempt::first()->consumed_at
        );

        $this->expectException(
            ValidationException::class
        );

        // Second exchange must not reach the provider.
        $flow->finish(

            $user,

            $organization->id,

            'google_sheets',

            $attempt['state'],

            $attempt['browser_proof'],

            'test-authorization-code'
        );
    }

    public function test_cross_organization_oauth_state_is_rejected(): void
    {
        [$user, $organization] =
            $this->publishedWorkflow();

        [$otherUser, $otherOrganization] =
            $this->publishedWorkflow();

        $flow = app(OAuthFlow::class);

        $attempt = $flow->start(

            $user,

            $organization->id,

            'google_sheets',

            'Google test'
        );

        $this->expectException(
            ValidationException::class
        );

        $flow->finish(

            $otherUser,

            $otherOrganization->id,

            'google_sheets',

            $attempt['state'],

            $attempt['browser_proof'],

            'test-code'
        );
    }

    public function test_invalid_browser_proof_is_rejected(): void
    {
        [$user, $organization] =
            $this->publishedWorkflow();

        $flow = app(OAuthFlow::class);

        $attempt = $flow->start(

            $user,

            $organization->id,

            'google_sheets',

            'Google test'
        );

        $this->expectException(
            ValidationException::class
        );

        $flow->finish(

            $user,

            $organization->id,

            'google_sheets',

            $attempt['state'],

            str_repeat('0', 64),

            'test-code'
        );
    }

    public function test_expired_oauth_attempt_is_rejected(): void
    {
        [$user, $organization] =
            $this->publishedWorkflow();

        $flow = app(OAuthFlow::class);

        $attempt = $flow->start(

            $user,

            $organization->id,

            'google_sheets',

            'Google test'
        );

        OAuthAttempt::query()->update([
            'expires_at' => now()->subMinute(),
        ]);

        $this->expectException(
            ValidationException::class
        );

        $flow->finish(

            $user,

            $organization->id,

            'google_sheets',

            $attempt['state'],

            $attempt['browser_proof'],

            'test-code'
        );
    }
}
