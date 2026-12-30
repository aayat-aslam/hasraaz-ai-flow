<?php

namespace Tests\Unit\Connectors;

use App\Exceptions\Execution\NodeFailedException;
use App\Models\IntegrationConnection;
use App\Services\Automation\Http\UrlPolicy;
use App\Services\Connectors\Actions\TokenAppAction;
use App\Services\Connectors\ConnectorRegistry;
use App\Services\Connectors\Http\ConnectorRequest;
use App\Services\Connectors\Http\ConnectorResponse;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class TokenAppActionTest extends TestCase
{
    private const TOKEN = 'test-token-0123456789';

    private const TELEGRAM = '123456:ABCDEFghijkl_mnop-qrstuvw';

    private const PAGE = '0123456789abcdef0123456789abcdef';

    private function request(string $key, array $parameters, array $input, ?array $secrets = null): ConnectorRequest
    {
        $registry = new ConnectorRegistry;
        $action = $registry->resolve($key);

        $request = $action->prepare(
            new IntegrationConnection([
                'provider' => $action->provider(),
                'status' => 'active',
                'secrets' => $secrets ?? match ($action->provider()) {
                    'telegram' => ['token' => self::TELEGRAM],
                    'trello' => ['api_key' => str_repeat('a1', 16), 'token' => self::TOKEN],
                    'jira' => ['site' => 'my-team.atlassian.net', 'email' => 'ann@example.com', 'token' => self::TOKEN],
                    default => ['token' => self::TOKEN],
                },
                'settings' => [],
            ]),
            $registry->validateParameters($action, $parameters),
            $input
        );

        // The check that ConnectorTransport does before it sends anything.
        app(UrlPolicy::class)->host($request->url, $request->allowedHosts);

        return $request;
    }

    #[DataProvider('requests')]
    public function test_request(
        string $key,
        array $parameters,
        array $input,
        string $url,
        ?array $body,
        array $headers
    ): void {
        $request = $this->request($key, $parameters, $input);

        $this->assertSame($body === null ? 'GET' : 'POST', $request->method);
        $this->assertSame($url, $request->url);
        $this->assertSame($body, $request->body === null ? null : json_decode($request->body, true));

        foreach ($headers as $header) {
            $this->assertContains($header, $request->headers);
        }
    }

    public static function requests(): array
    {
        $bearer = 'Authorization: Bearer '.self::TOKEN;
        $text = fn (string $value) => [['type' => 'text', 'text' => ['content' => $value]]];

        return [
            'telegram' => [
                'telegram.send_message',
                ['chat_id' => -1001234567890],
                ['text' => 'Hello', 'other' => 'x'],
                'https://api.telegram.org/bot'.self::TELEGRAM.'/sendMessage',
                ['chat_id' => '-1001234567890', 'text' => 'Hello', 'link_preview_options' => ['is_disabled' => true]],
                [],
            ],
            'notion' => [
                'notion.create_page',
                ['parent_page_id' => self::PAGE],
                ['title' => 'Order', 'text' => 'Late'],
                'https://api.notion.com/v1/pages',
                [
                    'parent' => ['type' => 'page_id', 'page_id' => self::PAGE],
                    'properties' => ['title' => ['title' => $text('Order')]],
                    'children' => [[
                        'object' => 'block',
                        'type' => 'paragraph',
                        'paragraph' => ['rich_text' => $text('Late')],
                    ]],
                ],
                [$bearer, 'Notion-Version: 2026-12-01'],
            ],
            'jira' => [
                'jira.create_issue',
                ['project' => 'SHOP', 'issue_type' => 'Task'],
                ['title' => "Late\norder", 'text' => "One\nTwo"],
                'https://my-team.atlassian.net/rest/api/2/issue',
                ['fields' => [
                    'project' => ['key' => 'SHOP'],
                    'issuetype' => ['name' => 'Task'],
                    'summary' => 'Late order',
                    'description' => "One\nTwo",
                ]],
                ['Authorization: Basic '.base64_encode('ann@example.com:'.self::TOKEN)],
            ],
            'github' => [
                'github.create_issue',
                ['repository' => 'my-team/shop.api'],
                ['title' => 'Bug', 'text' => 'Details'],
                'https://api.github.com/repos/my-team/shop.api/issues',
                ['title' => 'Bug', 'body' => 'Details'],
                [$bearer, 'User-Agent: workflow-connector'],
            ],
            'airtable adds' => [
                'airtable.create_record',
                ['base_id' => 'app0123456789abcd', 'table' => 'New orders/2026?'],
                ['fields' => ['Name' => 'Ann', 'Amount' => 5]],
                'https://api.airtable.com/v0/app0123456789abcd/New%20orders%2F2026%3F',
                ['fields' => ['Name' => 'Ann', 'Amount' => 5], 'typecast' => true],
                [$bearer],
            ],
            'airtable reads' => [
                'airtable.list_records',
                ['base_id' => 'app0123456789abcd', 'table' => 'Orders'],
                [],
                'https://api.airtable.com/v0/app0123456789abcd/Orders?maxRecords=20&pageSize=20',
                null,
                [$bearer],
            ],
            'hubspot' => [
                'hubspot.create_contact',
                [],
                ['email' => 'ann@example.com', 'firstname' => 'Ann', 'phone' => '', 'secret' => 'x'],
                'https://api.hubapi.com/crm/objects/2026-09/contacts',
                ['properties' => ['email' => 'ann@example.com', 'firstname' => 'Ann']],
                [$bearer],
            ],
            'trello' => [
                'trello.create_card',
                ['list_id' => '0123456789abcdef01234567'],
                ['title' => 'Call Ann'],
                'https://api.trello.com/1/cards',
                ['idList' => '0123456789abcdef01234567', 'name' => 'Call Ann', 'desc' => ''],
                ['Authorization: OAuth oauth_consumer_key="'.str_repeat('a1', 16).'", oauth_token="'.self::TOKEN.'"'],
            ],
        ];
    }

    public function test_long_notion_text_is_split_without_losing_anything(): void
    {
        $text = str_repeat('é😀', 1250);
        $body = json_decode($this->request(
            'notion.create_page',
            ['parent_page_id' => self::PAGE],
            ['title' => 'Long', 'text' => $text]
        )->body, true);

        $parts = array_column(array_column($body['children'][0]['paragraph']['rich_text'], 'text'), 'content');

        $this->assertCount(3, $parts);
        $this->assertSame($text, implode('', $parts));
    }

    #[DataProvider('refused')]
    public function test_wrong_parameters_and_input_are_refused(string $key, array $parameters, array $input): void
    {
        $this->expectException(ValidationException::class);

        $this->request($key, $parameters, $input);
    }

    public static function refused(): array
    {
        $title = ['title' => 'x'];
        $base = 'app0123456789abcd';
        $fields = ['fields' => ['Name' => 'Ann']];

        return [
            'chat' => ['telegram.send_message', ['chat_id' => 'https://t.me/x'], ['text' => 'x']],
            'chat list' => ['telegram.send_message', ['chat_id' => [1]], ['text' => 'x']],
            'no text' => ['telegram.send_message', ['chat_id' => '1'], []],
            'text too long' => ['telegram.send_message', ['chat_id' => '1'], ['text' => str_repeat('x', 4097)]],
            'page' => ['notion.create_page', ['parent_page_id' => 'abc'], $title],
            'no title' => ['notion.create_page', ['parent_page_id' => self::PAGE], ['text' => 'x']],
            'repository without owner' => ['github.create_issue', ['repository' => 'shop'], $title],
            'repository path up' => ['github.create_issue', ['repository' => 'team/..'], $title],
            'repository extra path' => ['github.create_issue', ['repository' => 'team/shop/pulls'], $title],
            'project' => ['jira.create_issue', ['project' => 'my shop', 'issue_type' => 'Task'], $title],
            'base' => ['airtable.create_record', ['base_id' => '../meta', 'table' => 'x'], $fields],
            'table path up' => ['airtable.create_record', ['base_id' => $base, 'table' => '..'], $fields],
            'values without columns' => ['airtable.create_record', ['base_id' => $base, 'table' => 'x'], ['fields' => ['Ann']]],
            'too many records' => ['airtable.list_records', ['base_id' => $base, 'table' => 'x', 'max_records' => 101], []],
            'email' => ['hubspot.create_contact', [], ['email' => 'ann']],
            'list' => ['trello.create_card', ['list_id' => 'x'], $title],
        ];
    }

    public function test_a_secret_that_could_change_the_request_is_refused(): void
    {
        foreach ([
            ['telegram.send_message', ['chat_id' => '1'], ['token' => '123456:abcdefghijklmnopqrstuvwxyz/../x']],
            ['trello.create_card', ['list_id' => str_repeat('a', 24)], ['api_key' => str_repeat('a', 32), 'token' => self::TOKEN.'", x="']],
        ] as [$key, $parameters, $secrets]) {
            try {
                $this->request($key, $parameters, ['text' => 'x', 'title' => 'x'], $secrets);
                $this->fail('It was accepted.');
            } catch (RuntimeException $exception) {
                $this->assertSame('Invalid connector credential.', $exception->getMessage());
            }
        }
    }

    #[DataProvider('results')]
    public function test_result(string $key, string $answer, array $result): void
    {
        $this->assertSame(
            $result,
            (new TokenAppAction($key))->normalize(new ConnectorResponse(200, $answer))
        );
    }

    public static function results(): array
    {
        return [
            ['telegram.send_message', '{"ok":true,"result":{"message_id":7,"text":"x"}}', ['message_id' => 7, 'success' => true]],
            ['notion.create_page', '{"id":"p1","url":"https://notion.so/p1"}', ['id' => 'p1', 'url' => 'https://notion.so/p1', 'success' => true]],
            ['jira.create_issue', '{"id":"39000","key":"SHOP-1","self":"x"}', ['key' => 'SHOP-1', 'success' => true]],
            ['github.create_issue', '{"id":9,"number":3,"html_url":"https://github.com/a/b/issues/3"}', ['number' => 3, 'url' => 'https://github.com/a/b/issues/3', 'success' => true]],
            ['airtable.create_record', '{"id":"rec1","fields":{}}', ['id' => 'rec1', 'success' => true]],
            ['airtable.list_records', '{"records":[{"id":"rec1","createdTime":"x","fields":{"Name":"Ann"}}]}', ['records' => [['id' => 'rec1', 'fields' => ['Name' => 'Ann']]]]],
            ['hubspot.create_contact', '{"id":"512","properties":{}}', ['id' => '512', 'success' => true]],
            ['trello.create_card', '{"id":"c1","url":"https://trello.com/c/x/1-a","shortUrl":"https://trello.com/c/x"}', ['id' => 'c1', 'url' => 'https://trello.com/c/x', 'success' => true]],
        ];
    }

    public function test_an_answer_without_a_confirmation_is_not_a_success(): void
    {
        foreach (array_keys(TokenAppAction::ACTIONS) as $key) {
            try {
                (new TokenAppAction($key))->normalize(new ConnectorResponse(200, '{}'));
                $this->fail("{$key} was accepted.");
            } catch (RuntimeException $exception) {
                $this->assertSame('Connector confirmation is incomplete.', $exception->getMessage());
            }
        }

        $this->expectException(NodeFailedException::class);
        (new TokenAppAction('telegram.send_message'))->normalize(new ConnectorResponse(200, '{"ok":false}'));
    }
}
