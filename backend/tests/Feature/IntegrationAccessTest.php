<?php

namespace Tests\Feature;

use App\Models\IntegrationConnection;
use App\Models\Organization;
use App\Models\Role;
use App\Models\User;
use App\Services\Connectors\Http\ConnectorResponse;
use App\Services\Connectors\Http\ConnectorTransport;
use App\Services\OrganizationService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class IntegrationAccessTest extends TestCase
{
    use RefreshDatabase;

    private const DISCORD = [
        'provider' => 'discord',
        'name' => 'Alerts',
        'configuration' => [
            'webhook_url' => 'https://discord.com/api/webhooks/12345678901234567/abcdefghijklmnopqrstuvwxyz',
        ],
    ];

    private User $user;

    private Organization $organization;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);

        $this->user = User::factory()->create();
        $this->organization = $this->organization('Main');

        config([
            'connectors.providers.slack.client_id' => 'client',
            'connectors.providers.slack.client_secret' => 'secret',
            'connectors.providers.gmail.client_id' => null,
            'automation.http.allowed_hosts' => ['api.example.com'],
        ]);
    }

    private function organization(string $name): Organization
    {
        return app(OrganizationService::class)->createForUser($this->user, $name);
    }

    private function send(
        string $method,
        string $path,
        array $data = [],
        ?Organization $organization = null
    ): TestResponse {
        return $this->actingAs($this->user, 'api')->json(
            $method,
            "/api/v1/integrations{$path}",
            $data,
            ['X-Organization-Id' => ($organization ?? $this->organization)->id]
        );
    }

    private function fakeSlack(): void
    {
        $this->mock(ConnectorTransport::class)
            ->shouldReceive('send')
            ->andReturn(new ConnectorResponse(200, json_encode([
                'ok' => true,
                'access_token' => 'slack-token',
                'token_type' => 'bot',
                'scope' => 'chat:write',
                'team' => ['id' => 'T123'],
            ])));
    }

    private function connectSlack(?Organization $organization = null): TestResponse
    {
        $start = $this->send('POST', '/oauth/slack/start', ['name' => 'Slack'], $organization)
            ->assertOk();

        return $this->send('POST', '/oauth/slack/finish', [
            'state' => $start->json('state'),
            'browser_proof' => $start->json('browser_proof'),
            'code' => 'code',
        ], $organization);
    }

    public function test_members_and_viewers_can_only_look(): void
    {
        $id = fake()->uuid();

        foreach (['member', 'viewer'] as $role) {
            $this->user->memberships()->update([
                'role_id' => Role::where('slug', $role)->value('id'),
            ]);

            $this->send('GET', '/catalog')->assertOk();
            $this->send('GET', '/connections')->assertOk();
            $this->send('POST', '/connections', self::DISCORD)->assertForbidden();
            $this->send('POST', '/oauth/slack/start', ['name' => 'x'])->assertForbidden();
            $this->send('POST', '/oauth/slack/finish')->assertForbidden();
            $this->send('DELETE', "/connections/{$id}")->assertForbidden();
        }
    }

    public function test_connection_can_be_added_and_disconnected_without_showing_secrets(): void
    {
        $created = $this->send('POST', '/connections', self::DISCORD)->assertCreated();
        $list = $this->send('GET', '/connections')->assertOk()->assertJsonCount(1, 'data');

        $this->assertStringNotContainsString('abcdefghij', $created->getContent().$list->getContent());

        $id = $created->json('data.id');
        $this->send('DELETE', "/connections/{$id}")->assertOk();

        $connection = IntegrationConnection::find($id);
        $this->assertSame('disconnected', $connection->status);
        $this->assertNull($connection->secrets);
    }

    public function test_connections_stay_inside_their_organization(): void
    {
        $id = $this->send('POST', '/connections', self::DISCORD)->json('data.id');
        $other = $this->organization('Other');

        $this->send('GET', '/connections', [], $other)->assertOk()->assertJsonCount(0, 'data');
        $this->send('DELETE', "/connections/{$id}", [], $other)->assertNotFound();
    }

    public function test_token_apps_are_connected_with_a_valid_token_only(): void
    {
        $token = 'test-token-0123456789';
        // There are more requests here than one person may send in a minute.
        $this->withoutMiddleware(ThrottleRequests::class);

        $apps = [
            'telegram' => ['token' => '123456:ABCDEFghijkl_mnop-qrstuvw'],
            'whatsapp' => ['phone_number_id' => '106540352242922', 'token' => $token],
            'facebook' => ['page_id' => '134895793791914', 'token' => $token],
            'instagram' => ['account_id' => '17841405822304914', 'token' => $token],
            'linkedin' => ['token' => $token],
            'twilio' => ['account_sid' => 'AC'.str_repeat('a1', 16), 'auth_token' => str_repeat('b2', 16)],
            'notion' => ['token' => $token],
            'jira' => ['site' => 'my-team.atlassian.net', 'email' => 'ann@example.com', 'token' => "{$token}+/=A"],
            'github' => ['token' => $token],
            'airtable' => ['token' => $token],
            'hubspot' => ['token' => $token],
            'trello' => ['api_key' => str_repeat('a1', 16), 'token' => $token],
            'figma' => ['token' => $token],
            'salesforce' => ['site' => 'my-team--test.sandbox.my.salesforce.com', 'client_id' => $token, 'client_secret' => $token],
            'zendesk' => ['site' => 'my-team.zendesk.com', 'client_id' => 'ai_flow', 'client_secret' => $token],
            'zoho_cliq' => ['site' => 'cliq.zoho.in', 'token' => $token],
            'autocad' => ['client_id' => $token, 'client_secret' => $token],
            'sap' => ['site' => 'my1-api.s4hana.cloud.sap', 'username' => 'ann', 'password' => 'p:ss word'],
            'tally' => ['url' => 'https://api.example.com/tally', 'company' => 'A & B Ltd', 'username' => 'ann', 'password' => 'secret word'],
        ];

        $this->send('POST', '/connections', [
            'provider' => 'trello',
            'name' => 'No key',
            'configuration' => ['token' => $token],
        ])->assertJsonValidationErrors('api_key');

        // Slack has a sign-in of its own.
        $this->send('POST', '/connections', [
            'provider' => 'slack',
            'name' => 'x',
            'configuration' => ['token' => $token],
        ])->assertJsonValidationErrors('provider');

        foreach ($apps as $provider => $secrets) {
            $send = fn (array $configuration) => $this->send('POST', '/connections', [
                'provider' => $provider,
                'name' => 'My app',
                'configuration' => $configuration + ['other' => 'x'],
            ]);

            // Spaces that were copied along are left out, and so is "other".
            $created = $send(array_map(fn (string $secret) => " {$secret}\n", $secrets))->assertCreated();

            $this->assertStringNotContainsString(end($secrets), $created->getContent());
            $this->assertSame($secrets, IntegrationConnection::find($created->json('data.id'))->secrets);

            foreach (array_keys($secrets) as $name) {
                $send([$name => "a\"b/../c\n:é"] + $secrets)->assertJsonValidationErrors($name);
            }
        }
    }

    public function test_jira_site_can_be_typed_in_different_ways(): void
    {
        foreach ([
            'My-Team' => 'my-team.atlassian.net',
            'https://my-team.atlassian.net/jira/projects' => 'my-team.atlassian.net',
            'my-team.example.com' => null,
            'atlassian.net' => null,
            'https://evil.example/my-team.atlassian.net' => null,
            'my-team.atlassian.net@evil.example' => null,
        ] as $typed => $site) {
            $answer = $this->send('POST', '/connections', [
                'provider' => 'jira',
                'name' => 'Jira',
                'configuration' => [
                    'site' => $typed,
                    'email' => 'ann@example.com',
                    'token' => 'test-token-0123456789',
                ],
            ]);

            $site
                ? $this->assertSame($site, IntegrationConnection::find($answer->assertCreated()->json('data.id'))->secrets['site'])
                : $answer->assertJsonValidationErrors('site');
        }
    }

    public function test_site_of_each_app_is_completed_and_checked(): void
    {
        $token = 'test-token-0123456789';

        foreach ([
            ['salesforce', 'My-Team', 'my-team.my.salesforce.com'],
            ['salesforce', 'my-team.my.salesforce.com.evil.example', null],
            ['zendesk', 'https://my-team.zendesk.com/agent', 'my-team.zendesk.com'],
            ['zendesk', 'my-team.example.com', null],
            ['zoho_cliq', 'https://cliq.zoho.eu/company/1', 'cliq.zoho.eu'],
            ['zoho_cliq', 'cliq.zoho.evil', null],
            ['sap', 'my1-api.s4hana.ondemand.com', 'my1-api.s4hana.ondemand.com'],
            ['sap', 'sap.example.com', null],
        ] as [$provider, $typed, $site]) {
            $answer = $this->send('POST', '/connections', [
                'provider' => $provider,
                'name' => 'x',
                'configuration' => [
                    'site' => $typed,
                    'token' => $token,
                    'client_id' => $token,
                    'client_secret' => $token,
                    'username' => 'ann',
                    'password' => 'secret',
                ],
            ]);

            $site
                ? $this->assertSame($site, IntegrationConnection::find($answer->assertCreated()->json('data.id'))->secrets['site'])
                : $answer->assertJsonValidationErrors('site');
        }
    }

    public function test_tally_needs_a_secure_address_on_an_allowed_host(): void
    {
        foreach (['https://other.example.net', 'http://api.example.com', 'https://api.example.com:9000', 'https://ann@api.example.com'] as $url) {
            $this->send('POST', '/connections', [
                'provider' => 'tally',
                'name' => 'x',
                'configuration' => ['url' => $url, 'company' => 'A', 'username' => 'ann', 'password' => 'secret'],
            ])->assertJsonValidationErrors('url');
        }
    }

    public function test_http_connection_needs_an_allowed_host(): void
    {
        $data = fn (string $host) => [
            'provider' => 'http',
            'name' => 'Shop',
            'configuration' => [
                'url' => "https://{$host}/orders",
                'method' => 'POST',
                'auth_type' => 'bearer',
                'token' => 'token',
            ],
        ];

        $this->send('POST', '/connections', $data('api.example.com'))->assertCreated();
        $this->send('POST', '/connections', $data('other.example.net'))->assertUnprocessable();
    }

    public function test_oauth_attempt_works_once_and_only_in_the_same_browser(): void
    {
        $this->fakeSlack();

        $start = $this->send('POST', '/oauth/slack/start', ['name' => 'Slack'])->assertOk();
        $finish = [
            'state' => $start->json('state'),
            'browser_proof' => $start->json('browser_proof'),
            'code' => 'code',
        ];

        $this->send('POST', '/oauth/slack/finish', ['browser_proof' => str_repeat('a', 64)] + $finish)
            ->assertUnprocessable();
        $response = $this->send('POST', '/oauth/slack/finish', $finish)->assertCreated();
        $this->assertStringNotContainsString('slack-token', $response->getContent());
        $this->send('POST', '/oauth/slack/finish', $finish)->assertUnprocessable();
    }

    public function test_oauth_needs_a_configured_oauth_provider(): void
    {
        $this->send('POST', '/oauth/gmail/start', ['name' => 'x'])->assertUnprocessable();
        $this->send('POST', '/oauth/discord/start', ['name' => 'x'])->assertNotFound();
    }

    public function test_expired_slack_connection_is_renewed_in_place(): void
    {
        $this->fakeSlack();
        $id = $this->connectSlack()->assertCreated()->json('data.id');

        // Still working, so there is nothing to renew.
        $this->connectSlack()->assertUnprocessable()->assertJsonValidationErrors('provider');

        // As ConnectionService leaves it when a refresh fails.
        IntegrationConnection::find($id)->update([
            'status' => 'reconnect_required',
            'secrets' => null,
            'credential_version' => 2,
        ]);

        // Another organization can't take it over.
        $this->connectSlack($this->organization('Other'))->assertUnprocessable();

        $this->connectSlack()->assertCreated()->assertJsonPath('data.id', $id);

        $connection = IntegrationConnection::sole();
        $this->assertSame('active', $connection->status);
        $this->assertSame('slack-token', $connection->secrets['access_token']);
        $this->assertSame(3, $connection->credential_version);
    }

    public function test_changes_are_rate_limited(): void
    {
        for ($i = 0; $i < 20; $i++) {
            $this->send('POST', '/connections')->assertUnprocessable();
        }

        $this->send('POST', '/connections')->assertTooManyRequests();
        $this->send('GET', '/connections')->assertOk();
    }
}
