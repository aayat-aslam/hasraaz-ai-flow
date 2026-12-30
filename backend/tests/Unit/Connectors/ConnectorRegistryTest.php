<?php

namespace Tests\Unit\Connectors;

use App\Models\IntegrationConnection;
use App\Services\Connectors\Actions\BuiltInAction;
use App\Services\Connectors\ConnectorRegistry;
use App\Services\Connectors\Http\ConnectorResponse;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Tests\TestCase;

class ConnectorRegistryTest extends TestCase
{
    private function connection(
        string $provider,
        array $secrets = [],
        array $settings = []
    ): IntegrationConnection {
        return new IntegrationConnection([

            'provider' => $provider,

            'status' => 'active',

            'secrets' => $secrets ?: [

                'access_token' => 'test-provider-access-token',
            ],

            'settings' => $settings,
        ]);
    }

    public function test_catalog_registers_all_actions(): void
    {
        $catalog = (new ConnectorRegistry)->catalog();

        $this->assertCount(
            39,
            $catalog['actions']
        );

        $this->assertCount(
            32,
            $catalog['providers']
        );
    }

    public function test_unknown_action_is_rejected(): void
    {
        $this->expectException(
            ValidationException::class
        );

        (new ConnectorRegistry)->resolve(
            'unknown.action'
        );
    }

    public function test_unexpected_parameters_are_rejected(): void
    {
        $registry = new ConnectorRegistry;

        $action = $registry->resolve(
            'slack.send_message'
        );

        $this->expectException(
            ValidationException::class
        );

        $registry->validateParameters(

            $action,

            [
                'channel_id' => 'C0123456789',

                'url' => 'https://example.com',
            ]
        );
    }

    public function test_google_sheets_append_request(): void
    {
        $action = new BuiltInAction(
            'google_sheets.append_rows'
        );

        $request = $action->prepare(

            $this->connection('google_sheets'),

            [
                'spreadsheet_id' => 'test-sheet',

                'range' => 'Sheet1!A1:B10',
            ],

            [
                'rows' => [
                    ['Customer', 100],
                ],
            ]
        );

        $this->assertSame(
            'POST',
            $request->method
        );

        $this->assertStringContainsString(

            'valueInputOption=RAW',

            $request->url
        );

        $this->assertSame(

            [['Customer', 100]],

            json_decode(
                $request->body,
                true
            )['values']
        );
    }

    public function test_google_sheets_read_request(): void
    {
        $request = (
        new BuiltInAction(
            'google_sheets.get_values'
        )
        )->prepare(

            $this->connection('google_sheets'),

            [
                'spreadsheet_id' => 'test-sheet',

                'range' => 'Sheet1!A1:B10',
            ],

            []
        );

        $this->assertSame(
            'GET',
            $request->method
        );

        $this->assertNull(
            $request->body
        );
    }

    public function test_gmail_creates_mime_message(): void
    {
        $request = (
        new BuiltInAction('gmail.send_email')
        )->prepare(

            $this->connection('gmail'),

            [

                'from' => 'sender@example.com',

                'to' => 'recipient@example.com',

                'subject' => 'Workflow test',
            ],

            [
                'text' => 'Test email',
            ]
        );

        $payload = json_decode(
            $request->body,
            true
        );

        $mime = base64_decode(

            strtr(
                $payload['raw'],
                '-_',
                '+/'
            )
        );

        $this->assertStringContainsString(

            'recipient@example.com',

            $mime
        );

        $this->assertStringContainsString(

            'Workflow test',

            $mime
        );
    }

    public function test_slack_request(): void
    {
        $request = (
        new BuiltInAction('slack.send_message')
        )->prepare(

            $this->connection('slack'),

            [
                'channel_id' => 'C0123456789',
            ],

            [
                'text' => 'Workflow completed',
            ]
        );

        $this->assertSame(

            'https://slack.com/api/chat.postMessage',

            $request->url
        );

        $this->assertFalse(

            json_decode(
                $request->body,
                true
            )['unfurl_links']
        );
    }

    public function test_slack_application_error_is_rejected(): void
    {
        $this->expectException(
            RuntimeException::class
        );

        (
        new BuiltInAction('slack.send_message')
        )->normalize(

            new ConnectorResponse(

                200,

                '{"ok":false,"error":"channel_not_found"}'
            )
        );
    }

    public function test_teams_request(): void
    {
        $request = (
        new BuiltInAction('teams.send_message')
        )->prepare(

            $this->connection('teams'),

            [

                'team_id' => '550e8400-e29b-41d4-a716-446655440000',

                'channel_id' => '19:test@thread.tacv2',
            ],

            [
                'text' => 'Teams message',
            ]
        );

        $this->assertStringStartsWith(

            'https://graph.microsoft.com/v1.0/teams/',

            $request->url
        );

        $this->assertSame(

            'text',

            json_decode(
                $request->body,
                true
            )['body']['contentType']
        );
    }

    public function test_discord_disables_mentions(): void
    {
        $request = (
        new BuiltInAction('discord.send_message')
        )->prepare(

            $this->connection(

                'discord',

                [
                    'webhook_token' => str_repeat('a', 40),
                ],

                [
                    'webhook_id' => '123456789012345678',
                ]
            ),

            [],

            [
                'text' => 'Test message',
            ]
        );

        $payload = json_decode(
            $request->body,
            true
        );

        $this->assertSame(

            [],

            $payload['allowed_mentions']['parse']
        );

        $this->assertStringEndsWith(

            '?wait=true',

            $request->url
        );
    }

    public function test_http_credential_is_bound_to_approved_url(): void
    {
        config([

            'automation.http.allowed_hosts' => [
                'api.example.com',
            ],
        ]);

        $request = (
        new BuiltInAction('http.request')
        )->prepare(

            $this->connection(

                'http',

                [
                    'token' => 'test-api-key',
                ],

                [
                    'url' => 'https://api.example.com/orders',

                    'method' => 'POST',

                    'auth_type' => 'api_key',
                ]
            ),

            [],

            [
                'amount' => 100,
            ]
        );

        $this->assertSame(

            'https://api.example.com/orders',

            $request->url
        );

        $this->assertContains(

            'X-API-Key: test-api-key',

            $request->headers
        );
    }

    public function test_http_result_does_not_expose_response_body(): void
    {
        $result = (
        new BuiltInAction('http.request')
        )->normalize(

            new ConnectorResponse(

                200,

                '{"token":"reflected-secret"}'
            )
        );

        $this->assertSame(

            [
                'status' => 200,

                'success' => true,
            ],

            $result
        );
    }
}
