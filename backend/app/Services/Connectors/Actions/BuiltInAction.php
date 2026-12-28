<?php

namespace App\Services\Connectors\Actions;

use App\Contracts\Connectors\ConnectorActionInterface;
use App\Exceptions\Execution\NodeFailedException;
use App\Models\IntegrationConnection;
use App\Services\Automation\Http\UrlPolicy;
use App\Services\Connectors\Http\ConnectorRequest;
use App\Services\Connectors\Http\ConnectorResponse;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\Mime\Email;

class BuiltInAction implements ConnectorActionInterface
{
    public const ACTIONS = [

        'google_sheets.get_values' =>
            'Read spreadsheet values',

        'google_sheets.append_rows' =>
            'Append spreadsheet rows',

        'gmail.send_email' =>
            'Send email',

        'slack.send_message' =>
            'Send channel message',

        'teams.send_message' =>
            'Send Teams channel message',

        'discord.send_message' =>
            'Send Discord message',

        'http.request' =>
            'Authenticated HTTP request',
    ];

    public function __construct(
        private readonly string $action
    ) {
        if (!array_key_exists(
            $action,
            self::ACTIONS
        )) {
            throw new RuntimeException(
                'Unknown connector action.'
            );
        }
    }

    public function key(): string
    {
        return $this->action;
    }

    public function provider(): string
    {
        return explode('.', $this->action)[0];
    }

    public function label(): string
    {
        return self::ACTIONS[$this->action];
    }

    public function rules(): array
    {
        return match ($this->action) {

            'google_sheets.get_values',
            'google_sheets.append_rows' => [

                'spreadsheet_id' => [
                    'required',
                    'string',
                    'max:150',
                    'regex:/^[A-Za-z0-9_-]+$/D',
                ],

                'range' => [
                    'required',
                    'string',
                    'max:150',
                ],
            ],

            'gmail.send_email' => [

                'from' => [
                    'required',
                    'email:rfc',
                    'max:254',
                ],

                'to' => [
                    'required',
                    'email:rfc',
                    'max:254',
                ],

                'subject' => [
                    'required',
                    'string',
                    'max:200',
                ],
            ],

            'slack.send_message' => [

                'channel_id' => [
                    'required',
                    'string',
                    'regex:/^[CG][A-Z0-9]{5,30}$/D',
                ],
            ],

            'teams.send_message' => [

                'team_id' => [
                    'required',
                    'uuid',
                ],

                'channel_id' => [
                    'required',
                    'string',
                    'max:200',
                    'regex:/^[A-Za-z0-9:@._-]+$/D',
                ],
            ],

            default => [],
        };
    }

    public function example(): array
    {
        return match ($this->action) {

            'google_sheets.get_values',
            'google_sheets.append_rows' => [

                'spreadsheet_id' => 'SPREADSHEET_ID',

                'range' => 'Sheet1!A1:C100',
            ],

            'gmail.send_email' => [

                'from' => 'sender@example.com',

                'to' => 'recipient@example.com',

                'subject' => 'Workflow notification',
            ],

            'slack.send_message' => [

                'channel_id' => 'C0123456789',
            ],

            'teams.send_message' => [

                'team_id' => 'TEAM_UUID',

                'channel_id' => 'CHANNEL_ID',
            ],

            default => [],
        };
    }

    public function prepare(
        IntegrationConnection $connection,
        array $parameters,
        mixed $input
    ): ConnectorRequest {
        if (
            $connection->provider !== $this->provider()
            || $connection->status !== 'active'
        ) {
            throw new RuntimeException(
                'Connector connection is unavailable.'
            );
        }

        return match ($this->action) {

            'google_sheets.get_values',
            'google_sheets.append_rows' =>
            $this->sheets(
                $connection,
                $parameters,
                $input
            ),

            'gmail.send_email' =>
            $this->gmail(
                $connection,
                $parameters,
                $input
            ),

            'slack.send_message' =>
            $this->slack(
                $connection,
                $parameters,
                $input
            ),

            'teams.send_message' =>
            $this->teams(
                $connection,
                $parameters,
                $input
            ),

            'discord.send_message' =>
            $this->discord(
                $connection,
                $input
            ),

            'http.request' =>
            $this->http(
                $connection,
                $input
            ),
        };
    }

    private function bearer(
        IntegrationConnection $connection
    ): array {
        $token =
            $connection->secrets['access_token'] ?? '';

        if (
            !is_string($token)
            || !preg_match(
                '/^[\x21-\x7e]+$/D',
                $token
            )
        ) {
            throw new RuntimeException(
                'Invalid connector access token.'
            );
        }

        return [

            'Authorization: Bearer ' . $token,
        ];
    }

    private function sheets(
        IntegrationConnection $connection,
        array $parameters,
        mixed $input
    ): ConnectorRequest {
        $spreadsheet = rawurlencode(
            $parameters['spreadsheet_id']
        );

        $range = rawurlencode(
            $parameters['range']
        );

        $url = 'https://sheets.googleapis.com/v4/spreadsheets/'
            . $spreadsheet
            . '/values/'
            . $range;

        if (
            $this->action ===
            'google_sheets.get_values'
        ) {
            return ConnectorRequest::json(

                'GET',

                $url,

                ['sheets.googleapis.com'],

                $this->bearer($connection),

                null
            );
        }

        if (!is_array($input)) {

            $this->invalidInput();
        }

        $rows = $input['rows'] ?? null;

        if (
            !is_array($rows)
            || !array_is_list($rows)
            || count($rows) < 1
            || count($rows) > 100
        ) {
            $this->invalidInput();
        }

        foreach ($rows as $row) {

            if (
                !is_array($row)
                || !array_is_list($row)
                || count($row) < 1
                || count($row) > 50
            ) {
                $this->invalidInput();
            }

            foreach ($row as $value) {

                if (
                    !is_scalar($value)
                    && $value !== null
                ) {
                    $this->invalidInput();
                }
            }
        }

        return ConnectorRequest::json(

            'POST',

            $url . ':append?valueInputOption=RAW&insertDataOption=INSERT_ROWS',

            ['sheets.googleapis.com'],

            $this->bearer($connection),

            [

                'majorDimension' => 'ROWS',

                'values' => $rows,
            ]
        );
    }

    private function gmail(
        IntegrationConnection $connection,
        array $parameters,
        mixed $input
    ): ConnectorRequest {
        foreach (['from', 'to', 'subject'] as $field) {

            if (preg_match(
                '/[\r\n\x00]/',
                $parameters[$field]
            )) {
                $this->invalidInput();
            }
        }

        $email = (new Email())

            ->from($parameters['from'])

            ->to($parameters['to'])

            ->subject($parameters['subject'])

            ->text(
                $this->message($input, 10000)
            );

        $raw = rtrim(
            strtr(
                base64_encode(
                    $email->toString()
                ),
                '+/',
                '-_'
            ),
            '='
        );

        return ConnectorRequest::json(

            'POST',

            'https://gmail.googleapis.com/gmail/v1/users/me/messages/send',

            ['gmail.googleapis.com'],

            $this->bearer($connection),

            ['raw' => $raw]
        );
    }

    private function slack(
        IntegrationConnection $connection,
        array $parameters,
        mixed $input
    ): ConnectorRequest {
        return ConnectorRequest::json(

            'POST',

            'https://slack.com/api/chat.postMessage',

            ['slack.com'],

            $this->bearer($connection),

            [

                'channel' =>
                    $parameters['channel_id'],

                'text' =>
                    $this->message($input, 4000),

                'mrkdwn' => false,

                'unfurl_links' => false,

                'unfurl_media' => false,
            ]
        );
    }

    private function teams(
        IntegrationConnection $connection,
        array $parameters,
        mixed $input
    ): ConnectorRequest {
        $team = rawurlencode(
            $parameters['team_id']
        );

        $channel = rawurlencode(
            $parameters['channel_id']
        );

        return ConnectorRequest::json(

            'POST',

            "https://graph.microsoft.com/v1.0/teams/{$team}/channels/{$channel}/messages",

            ['graph.microsoft.com'],

            $this->bearer($connection),

            [

                'body' => [

                    'contentType' => 'text',

                    'content' => $this->message(
                        $input,
                        4000
                    ),
                ],
            ]
        );
    }

    private function discord(
        IntegrationConnection $connection,
        mixed $input
    ): ConnectorRequest {
        $id = $connection->settings['webhook_id'] ?? '';

        $token =
            $connection->secrets['webhook_token'] ?? '';

        if (
            !preg_match('/^[0-9]{16,22}$/D', $id)
            || !preg_match(
                '/^[A-Za-z0-9._-]{20,200}$/D',
                $token
            )
        ) {
            throw new RuntimeException(
                'Invalid Discord webhook credential.'
            );
        }

        return ConnectorRequest::json(

            'POST',

            "https://discord.com/api/v10/webhooks/{$id}/{$token}?wait=true",

            ['discord.com'],

            [],

            [

                'content' => $this->message(
                    $input,
                    2000
                ),

                'allowed_mentions' => [

                    'parse' => [],
                ],
            ]
        );
    }

    private function http(
        IntegrationConnection $connection,
        mixed $input
    ): ConnectorRequest {
        $settings = $connection->settings;

        $secrets = $connection->secrets;

        $url = $settings['url'];

        // Revalidate the original platform allowlist.
        $host = app(UrlPolicy::class)->host($url);

        $header = match ($settings['auth_type']) {

            'bearer' =>

                'Authorization: Bearer '
                . $secrets['token'],

            'basic' =>

                'Authorization: Basic '
                . base64_encode(

                    $secrets['username']

                    . ':'

                    . $secrets['password']
                ),

            'api_key' =>

                'X-API-Key: '
                . $secrets['token'],

            default => throw new RuntimeException(
                'Unsupported HTTP credential.'
            ),
        };

        return ConnectorRequest::json(

            $settings['method'],

            $url,

            [$host],

            [$header],

            $input
        );
    }

    private function message(
        mixed $input,
        int $limit
    ): string {
        $data = is_array($input)
            ? $input
            : [];

        $validated = Validator::make(

            $data,

            [

                'text' => [

                    'required',

                    'string',

                    'max:' . $limit,
                ],
            ]

        )->validate();

        return $validated['text'];
    }

    public function normalize(
        ConnectorResponse $response
    ): array {
        if (!$response->successful()) {

            throw new RuntimeException(
                'Connector request failed.'
            );
        }

        if ($this->action === 'http.request') {

            // Never expose a response that could echo credentials.
            return [
                'status' => $response->status,
                'success' => true,
            ];
        }

        $data = $response->json();

        return match ($this->action) {

            'google_sheets.get_values' => [

                'range' => $data['range'] ?? null,

                'rows' => $data['values'] ?? [],
            ],

            'google_sheets.append_rows' => [

                'updated_rows' =>
                    $data['updates']['updatedRows'] ?? 0,

                'updated_range' =>
                    $data['updates']['updatedRange'] ?? null,
            ],

            'gmail.send_email',
            'teams.send_message',
            'discord.send_message' => [

                'id' => $this->requiredString(
                    $data['id'] ?? null
                ),

                'success' => true,
            ],

            'slack.send_message' =>
            $this->slackResult($data),
        };
    }

    private function slackResult(array $data): array
    {
        if (($data['ok'] ?? null) !== true) {

            $error = $data['error'] ?? null;

            // After these two, Slack may still have posted the message.
            if (
                ($data['ok'] ?? null) !== false
                || !is_string($error)
                || in_array(
                    $error,
                    ['fatal_error', 'internal_error'],
                    true
                )
            ) {
                throw new RuntimeException(
                    'Slack did not confirm the message.'
                );
            }

            throw new NodeFailedException(
                preg_match('/^[a-z_]{1,60}$/D', $error)
                    ? "Slack rejected the message: {$error}."
                    : 'Slack rejected the message.'
            );
        }

        return [

            'channel' => $this->requiredString(
                $data['channel'] ?? null
            ),

            'timestamp' => $this->requiredString(
                $data['ts'] ?? null
            ),

            'success' => true,
        ];
    }

    private function requiredString(mixed $value): string
    {
        if (!is_string($value) || $value === '') {

            throw new RuntimeException(
                'Connector confirmation is incomplete.'
            );
        }

        return $value;
    }

    private function invalidInput(): never
    {
        throw ValidationException::withMessages([
            'input' => [
                'Invalid connector input.',
            ],
        ]);
    }
}
