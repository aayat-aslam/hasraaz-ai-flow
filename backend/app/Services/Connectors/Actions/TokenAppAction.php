<?php

namespace App\Services\Connectors\Actions;

use App\Exceptions\Execution\NodeFailedException;
use App\Services\Connectors\Http\ConnectorRequest;
use App\Services\Connectors\Http\ConnectorResponse;
use RuntimeException;

/**
 * Apps that are connected with a token the user pastes, without a sign-in.
 */
class TokenAppAction extends AppAction
{
    public const ACTIONS = [
        'telegram.send_message' => 'Send Telegram message',
        'notion.create_page' => 'Create page',
        'jira.create_issue' => 'Create Jira issue',
        'github.create_issue' => 'Create issue',
        'airtable.create_record' => 'Add record',
        'airtable.list_records' => 'Read records',
        'hubspot.create_contact' => 'Create contact',
        'trello.create_card' => 'Create card',
    ];

    public function rules(): array
    {
        $airtable = [
            'base_id' => ['required', 'string', 'regex:/^app[A-Za-z0-9]{10,30}$/D'],
            // "." and ".." would point to another address.
            'table' => ['required', 'string', 'max:255', 'not_regex:/^\.{1,2}$/D'],
        ];

        return match ($this->action) {
            // A chat ID is a number, and negative for a group.
            'telegram.send_message' => [
                'chat_id' => ['required', 'regex:/^(-?[0-9]{1,20}|@[A-Za-z][A-Za-z0-9_]{3,31})$/D'],
            ],
            'notion.create_page' => [
                'parent_page_id' => [
                    'required',
                    'string',
                    'regex:/^([a-f0-9]{32}|[a-f0-9]{8}(-[a-f0-9]{4}){3}-[a-f0-9]{12})$/Di',
                ],
            ],
            'jira.create_issue' => [
                'project' => ['required', 'string', 'regex:/^[A-Z][A-Z0-9_]{1,30}$/D'],
                'issue_type' => ['required', 'string', 'max:60'],
            ],
            'github.create_issue' => [
                'repository' => [
                    'required',
                    'string',
                    'regex:~^[A-Za-z0-9_-]{1,100}/(?!\.{1,2}$)[A-Za-z0-9._-]{1,100}$~D',
                ],
            ],
            'airtable.create_record' => $airtable,
            'airtable.list_records' => $airtable + [
                'max_records' => ['sometimes', 'integer', 'between:1,100'],
            ],
            'trello.create_card' => [
                'list_id' => ['required', 'string', 'regex:/^[a-f0-9]{24}$/Di'],
            ],
            default => [],
        };
    }

    public function example(): array
    {
        return match ($this->action) {
            'telegram.send_message' => ['chat_id' => '123456789'],
            'notion.create_page' => ['parent_page_id' => 'PAGE_ID'],
            'jira.create_issue' => ['project' => 'SHOP', 'issue_type' => 'Task'],
            'github.create_issue' => ['repository' => 'owner/repository'],
            'airtable.create_record' => [
                'base_id' => 'BASE_ID',
                'table' => 'Orders',
            ],
            'airtable.list_records' => [
                'base_id' => 'BASE_ID',
                'table' => 'Orders',
                'max_records' => 20,
            ],
            'trello.create_card' => ['list_id' => 'LIST_ID'],
            default => [],
        };
    }

    protected function request(
        #[\SensitiveParameter]
        array $secrets,
        array $parameters,
        array $input
    ): ConnectorRequest {
        return match ($this->action) {
            'telegram.send_message' => $this->telegram($secrets, $parameters, $input),
            'notion.create_page' => $this->notion($secrets, $parameters, $input),
            'jira.create_issue' => $this->jira($secrets, $parameters, $input),
            'github.create_issue' => $this->github($secrets, $parameters, $input),
            'airtable.create_record',
            'airtable.list_records' => $this->airtable($secrets, $parameters, $input),
            'hubspot.create_contact' => $this->hubspot($secrets, $input),
            'trello.create_card' => $this->trello($secrets, $parameters, $input),
        };
    }

    private function telegram(
        #[\SensitiveParameter]
        array $secrets,
        array $parameters,
        array $input
    ): ConnectorRequest {
        $data = $this->validated($input, [
            'text' => ['required', 'string', 'max:4096'],
        ]);

        return ConnectorRequest::json(
            'POST',
            "https://api.telegram.org/bot{$secrets['token']}/sendMessage",
            ['api.telegram.org'],
            [],
            [
                'chat_id' => (string) $parameters['chat_id'],
                'text' => $data['text'],
                'link_preview_options' => ['is_disabled' => true],
            ]
        );
    }

    private function notion(
        #[\SensitiveParameter]
        array $secrets,
        array $parameters,
        array $input
    ): ConnectorRequest {
        $data = $this->validated($input, [
            'title' => ['required', 'string', 'max:500'],
            'text' => ['nullable', 'string', 'max:20000'],
        ]);

        $body = [
            'parent' => [
                'type' => 'page_id',
                'page_id' => $parameters['parent_page_id'],
            ],
            'properties' => [
                'title' => ['title' => $this->richText($data['title'])],
            ],
        ];

        if (($data['text'] ?? '') !== '') {
            $body['children'] = [[
                'object' => 'block',
                'type' => 'paragraph',
                'paragraph' => ['rich_text' => $this->richText($data['text'])],
            ]];
        }

        return ConnectorRequest::json(
            'POST',
            'https://api.notion.com/v1/pages',
            ['api.notion.com'],
            [
                $this->bearer($secrets),
                'Notion-Version: 2026-12-01',
            ],
            $body
        );
    }

    /**
     * Notion takes at most 2000 characters in one piece of text. The pieces
     * are half as long, since it may count an emoji as two.
     */
    private function richText(string $text): array
    {
        return array_map(
            fn (string $part) => [
                'type' => 'text',
                'text' => ['content' => $part],
            ],
            mb_str_split($text, 1000)
        );
    }

    private function jira(
        #[\SensitiveParameter]
        array $secrets,
        array $parameters,
        array $input
    ): ConnectorRequest {
        $data = $this->validated($input, [
            'title' => ['required', 'string', 'max:255'],
            'text' => ['nullable', 'string', 'max:20000'],
        ]);

        // Version 2 takes the description as plain text.
        return ConnectorRequest::json(
            'POST',
            "https://{$secrets['site']}/rest/api/2/issue",
            [$secrets['site']],
            [$this->basic($secrets['email'], $secrets['token'])],
            [
                'fields' => [
                    'project' => ['key' => $parameters['project']],
                    'issuetype' => ['name' => $parameters['issue_type']],
                    // Jira refuses a title with a line break.
                    'summary' => preg_replace('/\s+/u', ' ', $data['title']),
                    'description' => $data['text'] ?? '',
                ],
            ]
        );
    }

    private function github(
        #[\SensitiveParameter]
        array $secrets,
        array $parameters,
        array $input
    ): ConnectorRequest {
        $data = $this->validated($input, [
            'title' => ['required', 'string', 'max:256'],
            'text' => ['nullable', 'string', 'max:20000'],
        ]);

        return ConnectorRequest::json(
            'POST',
            "https://api.github.com/repos/{$parameters['repository']}/issues",
            ['api.github.com'],
            [
                $this->bearer($secrets),
                'X-GitHub-Api-Version: 2026-03-10',
                // GitHub refuses requests without one.
                'User-Agent: workflow-connector',
            ],
            [
                'title' => $data['title'],
                'body' => $data['text'] ?? '',
            ]
        );
    }

    private function airtable(
        #[\SensitiveParameter]
        array $secrets,
        array $parameters,
        array $input
    ): ConnectorRequest {
        $url = "https://api.airtable.com/v0/{$parameters['base_id']}/"
            .rawurlencode($parameters['table']);

        if ($this->action === 'airtable.list_records') {
            $limit = (int) ($parameters['max_records'] ?? 20);

            return ConnectorRequest::json(
                'GET',
                "{$url}?maxRecords={$limit}&pageSize={$limit}",
                ['api.airtable.com'],
                [$this->bearer($secrets)],
                null
            );
        }

        $data = $this->validated($input, [
            'fields' => [
                'required',
                'array',
                'max:100',
                function (string $attribute, mixed $value, \Closure $fail) {
                    if (is_array($value) && array_is_list($value)) {
                        $fail('The fields field must give each value the name of its column.');
                    }
                },
            ],
        ]);

        return ConnectorRequest::json(
            'POST',
            $url,
            ['api.airtable.com'],
            [$this->bearer($secrets)],
            [
                'fields' => $data['fields'],
                // Lets a text such as "42" go into a number column.
                'typecast' => true,
            ]
        );
    }

    private function hubspot(
        #[\SensitiveParameter]
        array $secrets,
        array $input
    ): ConnectorRequest {
        $optional = ['nullable', 'string', 'max:255'];

        $data = $this->validated($input, [
            'email' => ['required', 'email:rfc', 'max:254'],
            'firstname' => $optional,
            'lastname' => $optional,
            'phone' => $optional,
            'company' => $optional,
        ]);

        return ConnectorRequest::json(
            'POST',
            'https://api.hubapi.com/crm/objects/2026-09/contacts',
            ['api.hubapi.com'],
            [$this->bearer($secrets)],
            [
                'properties' => array_filter(
                    $data,
                    fn (?string $value) => $value !== null && $value !== ''
                ),
            ]
        );
    }

    private function trello(
        #[\SensitiveParameter]
        array $secrets,
        array $parameters,
        array $input
    ): ConnectorRequest {
        $data = $this->validated($input, [
            'title' => ['required', 'string', 'max:500'],
            'text' => ['nullable', 'string', 'max:16000'],
        ]);

        return ConnectorRequest::json(
            'POST',
            'https://api.trello.com/1/cards',
            ['api.trello.com'],
            [
                "Authorization: OAuth oauth_consumer_key=\"{$secrets['api_key']}\", oauth_token=\"{$secrets['token']}\"",
            ],
            [
                'idList' => $parameters['list_id'],
                'name' => $data['title'],
                'desc' => $data['text'] ?? '',
            ]
        );
    }

    public function normalize(ConnectorResponse $response): array
    {
        if (! $response->successful()) {
            throw new RuntimeException('Connector request failed.');
        }

        $data = $response->json();

        return match ($this->action) {
            'telegram.send_message' => $this->telegramResult($data),
            'jira.create_issue' => [
                'key' => $this->required($data['key'] ?? null),
                'success' => true,
            ],
            'github.create_issue' => [
                'number' => $this->required($data['number'] ?? null),
                'url' => $data['html_url'] ?? null,
                'success' => true,
            ],
            'airtable.list_records' => ['records' => $this->records($data)],
            'airtable.create_record',
            'hubspot.create_contact' => [
                'id' => $this->required($data['id'] ?? null),
                'success' => true,
            ],
            'notion.create_page',
            'trello.create_card' => [
                'id' => $this->required($data['id'] ?? null),
                'url' => $data['shortUrl'] ?? $data['url'] ?? null,
                'success' => true,
            ],
        };
    }

    private function telegramResult(array $data): array
    {
        if (($data['ok'] ?? null) === false) {
            throw new NodeFailedException('Telegram rejected the message.');
        }

        return [
            'message_id' => $this->required($data['result']['message_id'] ?? null),
            'success' => true,
        ];
    }

    private function records(array $data): array
    {
        if (! is_array($data['records'] ?? null)) {
            throw new RuntimeException('Connector confirmation is incomplete.');
        }

        return array_map(
            fn (array $record) => [
                'id' => $record['id'] ?? null,
                'fields' => $record['fields'] ?? [],
            ],
            array_values($data['records'])
        );
    }
}
