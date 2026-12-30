<?php

namespace App\Services\Connectors\Actions;

use App\Contracts\Connectors\FollowUpActionInterface;
use App\Exceptions\Execution\NodeFailedException;
use App\Models\IntegrationConnection;
use App\Services\Connectors\Http\ConnectorRequest;
use App\Services\Connectors\Http\ConnectorResponse;
use Closure;
use RuntimeException;

/**
 * Posts on social networks, and messages to phones.
 */
class SocialAppAction extends AppAction implements FollowUpActionInterface
{
    public const ACTIONS = [
        'whatsapp.send_message' => 'Send WhatsApp message',
        'whatsapp.send_template' => 'Send WhatsApp template',
        'facebook.create_post' => 'Post on Facebook Page',
        'instagram.create_post' => 'Post picture on Instagram',
        'x.create_post' => 'Post on X',
        'linkedin.create_post' => 'Post on LinkedIn',
        'twilio.send_sms' => 'Send SMS',
    ];

    public function rules(): array
    {
        $phone = ['required', 'string', 'regex:'.self::PHONE];

        return match ($this->action) {
            'whatsapp.send_message' => ['to' => $phone],
            'whatsapp.send_template' => [
                'to' => $phone,
                'template' => ['required', 'string', 'regex:/^[a-z0-9_]{1,512}$/D'],
                'language' => ['required', 'string', 'regex:/^[a-z]{2,3}(_[A-Za-z]{2,4})?$/D'],
            ],
            'linkedin.create_post' => [
                'organization_id' => ['sometimes', 'regex:/^[0-9]{1,20}$/D'],
            ],
            'twilio.send_sms' => [
                // A number, a messaging service, or a name of the sender.
                'from' => [
                    'required',
                    'string',
                    'regex:/^(\+[1-9][0-9]{6,14}|MG[0-9a-fA-F]{32}|[A-Za-z0-9 ]{1,11})$/D',
                ],
                'to' => $phone,
            ],
            default => [],
        };
    }

    public function example(): array
    {
        return match ($this->action) {
            'whatsapp.send_message' => ['to' => '+911234567890'],
            'whatsapp.send_template' => [
                'to' => '+911234567890',
                'template' => 'order_update',
                'language' => 'en',
            ],
            'twilio.send_sms' => [
                'from' => '+15551234567',
                'to' => '+911234567890',
            ],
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
            'whatsapp.send_message',
            'whatsapp.send_template' => $this->whatsapp($secrets, $parameters, $input),
            'facebook.create_post' => $this->facebook($secrets, $input),
            'instagram.create_post' => $this->instagram($secrets, $input),
            'x.create_post' => ConnectorRequest::json(
                'POST',
                'https://api.x.com/2/tweets',
                ['api.x.com'],
                [$this->bearer($secrets)],
                // X counts links and emoji in its own way, so it checks the
                // length. A paid account may write more than 280 characters.
                ['text' => $this->text($input, 25000)]
            ),
            'linkedin.create_post' => $this->linkedin($secrets, $parameters, $input),
            'twilio.send_sms' => $this->sms($secrets, $parameters, $input),
        };
    }

    private function text(array $input, int $limit): string
    {
        return $this->validated($input, [
            'text' => ['required', 'string', "max:{$limit}"],
        ])['text'];
    }

    private function meta(
        #[\SensitiveParameter]
        array $secrets,
        string $method,
        string $path,
        ?array $body
    ): ConnectorRequest {
        return ConnectorRequest::json(
            $method,
            'https://graph.facebook.com/'.config('connectors.versions.meta').'/'.$path,
            ['graph.facebook.com'],
            [$this->bearer($secrets)],
            $body
        );
    }

    private function whatsapp(
        #[\SensitiveParameter]
        array $secrets,
        array $parameters,
        array $input
    ): ConnectorRequest {
        $message = [
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            'to' => $parameters['to'],
        ];

        if ($this->action === 'whatsapp.send_message') {
            $message += [
                'type' => 'text',
                'text' => [
                    'preview_url' => false,
                    'body' => $this->text($input, 4096),
                ],
            ];
        } else {
            $values = $this->validated($input, [
                'values' => ['nullable', 'list', 'max:20'],
                'values.*' => [
                    'required',
                    'max:1024',
                    function (string $attribute, mixed $value, Closure $fail) {
                        if (! is_string($value) && ! is_int($value) && ! is_float($value)) {
                            $fail('Each of the values must be a text or a number.');
                        }
                    },
                ],
            ])['values'] ?? [];

            $template = [
                'name' => $parameters['template'],
                'language' => ['code' => $parameters['language']],
            ];

            if ($values !== []) {
                $template['components'] = [[
                    'type' => 'body',
                    'parameters' => array_map(
                        fn (string|int|float $value) => [
                            'type' => 'text',
                            'text' => (string) $value,
                        ],
                        $values
                    ),
                ]];
            }

            $message += ['type' => 'template', 'template' => $template];
        }

        return $this->meta($secrets, 'POST', "{$secrets['phone_number_id']}/messages", $message);
    }

    private function facebook(
        #[\SensitiveParameter]
        array $secrets,
        array $input
    ): ConnectorRequest {
        $data = $this->validated($input, [
            'text' => ['required', 'string', 'max:20000'],
            'link' => ['nullable', 'url:http,https', 'max:2000'],
        ]);

        return $this->meta(
            $secrets,
            'POST',
            "{$secrets['page_id']}/feed",
            ['message' => $data['text']]
                + (($data['link'] ?? '') === '' ? [] : ['link' => $data['link']])
        );
    }

    /**
     * Instagram first fetches the picture. followUp() publishes it.
     */
    private function instagram(
        #[\SensitiveParameter]
        array $secrets,
        array $input
    ): ConnectorRequest {
        $data = $this->validated($input, [
            'image_url' => ['required', 'url:https', 'max:2000'],
            'text' => ['nullable', 'string', 'max:2200'],
        ]);

        return $this->meta($secrets, 'POST', "{$secrets['account_id']}/media", [
            'image_url' => $data['image_url'],
            'caption' => $data['text'] ?? '',
        ]);
    }

    private function linkedin(
        #[\SensitiveParameter]
        array $secrets,
        array $parameters,
        array $input
    ): ConnectorRequest {
        // Before the first request, so nothing is sent when it is missing.
        $text = $this->text($input, 3000);

        if (isset($parameters['organization_id'])) {
            return $this->linkedinPost(
                $secrets,
                "urn:li:organization:{$parameters['organization_id']}",
                $text
            );
        }

        // Tells who the token belongs to. followUp() posts as that person.
        return ConnectorRequest::json(
            'GET',
            'https://api.linkedin.com/v2/userinfo',
            ['api.linkedin.com'],
            [$this->bearer($secrets)],
            null
        );
    }

    private function linkedinPost(
        #[\SensitiveParameter]
        array $secrets,
        string $author,
        string $text
    ): ConnectorRequest {
        return ConnectorRequest::json(
            'POST',
            'https://api.linkedin.com/rest/posts',
            ['api.linkedin.com'],
            [
                $this->bearer($secrets),
                'X-Restli-Protocol-Version: 2.0.0',
                'Linkedin-Version: '.config('connectors.versions.linkedin'),
            ],
            [
                'author' => $author,
                // LinkedIn reads these as markup unless they are escaped. A
                // "#" stays, so that hashtags work.
                'commentary' => preg_replace('/[\\\\|{}@\[\]()<>*_~]/', '\\\\$0', $text),
                'visibility' => 'PUBLIC',
                'distribution' => [
                    'feedDistribution' => 'MAIN_FEED',
                    'targetEntities' => [],
                    'thirdPartyDistributionChannels' => [],
                ],
                'lifecycleState' => 'PUBLISHED',
                'isReshareDisabledByAuthor' => false,
            ]
        );
    }

    private function sms(
        #[\SensitiveParameter]
        array $secrets,
        array $parameters,
        array $input
    ): ConnectorRequest {
        $service = str_starts_with($parameters['from'], 'MG') && strlen($parameters['from']) === 34;

        return new ConnectorRequest(
            'POST',
            "https://api.twilio.com/2010-04-01/Accounts/{$secrets['account_sid']}/Messages.json",
            ['api.twilio.com'],
            [
                $this->basic($secrets['account_sid'], $secrets['auth_token']),
                'Content-Type: application/x-www-form-urlencoded',
                'Accept: application/json',
            ],
            http_build_query([
                'To' => $parameters['to'],
                $service ? 'MessagingServiceSid' : 'From' => $parameters['from'],
                'Body' => $this->text($input, 1600),
            ])
        );
    }

    public function followUp(
        IntegrationConnection $connection,
        array $parameters,
        mixed $input,
        ConnectorRequest $sent,
        ConnectorResponse $response
    ): ?ConnectorRequest {
        if (
            $this->action === 'linkedin.create_post'
            && $sent->method === 'GET'
        ) {
            $id = $response->json()['sub'] ?? null;

            if (! is_string($id) || ! preg_match('/^[A-Za-z0-9_-]{1,100}$/D', $id)) {
                throw new NodeFailedException('LinkedIn did not say who the token belongs to.');
            }

            return $this->linkedinPost(
                $this->secrets($connection),
                "urn:li:person:{$id}",
                $this->text((array) $input, 3000)
            );
        }

        if (
            $this->action === 'instagram.create_post'
            && ! str_ends_with($sent->url, '/media_publish')
        ) {
            return $this->publishPicture(
                $this->secrets($connection),
                $sent,
                $response->json()
            );
        }

        return null;
    }

    private function publishPicture(
        #[\SensitiveParameter]
        array $secrets,
        ConnectorRequest $sent,
        array $data
    ): ConnectorRequest {
        if ($sent->method === 'POST') {
            $id = (string) $this->required($data['id'] ?? null);

            if (! preg_match('/^[0-9]{1,40}$/D', $id)) {
                throw new RuntimeException('Invalid Instagram picture.');
            }

            return $this->meta($secrets, 'GET', "{$id}?fields=status_code", null);
        }

        return match ($data['status_code'] ?? null) {
            'IN_PROGRESS' => $sent,
            'FINISHED' => $this->meta(
                $secrets,
                'POST',
                "{$secrets['account_id']}/media_publish",
                ['creation_id' => basename(parse_url($sent->url, PHP_URL_PATH))]
            ),
            default => throw new NodeFailedException(
                'Instagram could not use the picture. It must be a JPEG that everyone can open.'
            ),
        };
    }

    public function normalize(ConnectorResponse $response): array
    {
        if (! $response->successful()) {
            throw new RuntimeException('Connector request failed.');
        }

        // LinkedIn confirms with the status alone, without any content.
        if ($this->action === 'linkedin.create_post') {
            if ($response->status !== 201) {
                throw new RuntimeException('Connector confirmation is incomplete.');
            }

            return ['success' => true];
        }

        $data = $response->json();

        $id = (string) $this->required(match ($this->provider()) {
            'whatsapp' => $data['messages'][0]['id'] ?? null,
            'x' => $data['data']['id'] ?? null,
            'twilio' => $data['sid'] ?? null,
            default => $data['id'] ?? null,
        });

        return match ($this->provider()) {
            'facebook' => ['id' => $id, 'url' => "https://www.facebook.com/{$id}"],
            'x' => ['id' => $id, 'url' => "https://x.com/i/web/status/{$id}"],
            default => ['id' => $id],
        } + ['success' => true];
    }
}
