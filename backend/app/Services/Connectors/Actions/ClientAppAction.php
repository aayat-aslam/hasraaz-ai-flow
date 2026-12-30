<?php

namespace App\Services\Connectors\Actions;

use App\Contracts\Connectors\FollowUpActionInterface;
use App\Models\IntegrationConnection;
use App\Services\Connectors\Http\ConnectorRequest;
use App\Services\Connectors\Http\ConnectorResponse;
use RuntimeException;

/**
 * Apps that are connected with a client ID and secret. Each run first gets a
 * short-lived token with them, then does its work.
 */
class ClientAppAction extends AppAction implements FollowUpActionInterface
{
    public const ACTIONS = [
        'salesforce.create_lead' => 'Create lead',
        'zendesk.create_ticket' => 'Create ticket',
        'autocad.convert_to_pdf' => 'Convert drawing to PDF',
        'autocad.get_conversion' => 'Check conversion',
    ];

    public function rules(): array
    {
        return [];
    }

    public function example(): array
    {
        return [];
    }

    protected function request(
        #[\SensitiveParameter]
        array $secrets,
        array $parameters,
        array $input
    ): ConnectorRequest {
        // Checks the input before anything is sent.
        $this->work($secrets, $input);

        [$url, $scope] = match ($this->provider()) {
            'salesforce' => ["https://{$secrets['site']}/services/oauth2/token", []],
            'zendesk' => ["https://{$secrets['site']}/oauth/tokens", ['scope' => 'tickets:write']],
            'autocad' => [
                'https://developer.api.autodesk.com/authentication/v2/token',
                ['scope' => 'code:all'],
            ],
        };

        return ConnectorRequest::form(
            $url,
            [parse_url($url, PHP_URL_HOST)],
            [],
            [
                'grant_type' => 'client_credentials',
                'client_id' => $secrets['client_id'],
                'client_secret' => $secrets['client_secret'],
            ] + $scope
        );
    }

    public function followUp(
        IntegrationConnection $connection,
        array $parameters,
        mixed $input,
        ConnectorRequest $sent,
        ConnectorResponse $response
    ): ?ConnectorRequest {
        // Only the request for the token is marked like this.
        if (! $sent->oauth) {
            return null;
        }

        $token = $response->json()['access_token'] ?? null;

        if (! is_string($token) || ! preg_match('/^[\x21-\x7e]{1,16384}$/D', $token)) {
            throw new RuntimeException('Invalid connector access token.');
        }

        [$method, $url, $body] = $this->work(
            $this->secrets($connection),
            is_array($input) ? $input : []
        );

        return ConnectorRequest::json(
            $method,
            $url,
            [parse_url($url, PHP_URL_HOST)],
            [$this->bearer(['token' => $token])],
            $body
        );
    }

    /**
     * The method, address and content of the request that does the work.
     */
    private function work(
        #[\SensitiveParameter]
        array $secrets,
        array $input
    ): array {
        $autocad = 'https://developer.api.autodesk.com/da/us-east/v3/workitems';

        return match ($this->action) {
            'salesforce.create_lead' => [
                'POST',
                "https://{$secrets['site']}/services/data/"
                    .config('connectors.versions.salesforce').'/sobjects/Lead',
                $this->lead($input),
            ],
            'zendesk.create_ticket' => [
                'POST',
                "https://{$secrets['site']}/api/v2/tickets",
                ['ticket' => $this->ticket($input)],
            ],
            'autocad.convert_to_pdf' => ['POST', $autocad, $this->conversion($input)],
            'autocad.get_conversion' => [
                'GET',
                $autocad.'/'.$this->validated($input, [
                    'id' => ['required', 'string', 'regex:/^[A-Za-z0-9-]{1,100}$/D'],
                ])['id'],
                null,
            ],
        };
    }

    private function lead(array $input): array
    {
        $data = $this->validated($input, [
            'lastname' => ['required', 'string', 'max:80'],
            'company' => ['required', 'string', 'max:255'],
            'firstname' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email:rfc', 'max:80'],
            'phone' => ['nullable', 'string', 'max:40'],
            'text' => ['nullable', 'string', 'max:20000'],
        ]);

        return array_filter([
            'LastName' => $data['lastname'],
            'Company' => $data['company'],
            'FirstName' => $data['firstname'] ?? null,
            'Email' => $data['email'] ?? null,
            'Phone' => $data['phone'] ?? null,
            'Description' => $data['text'] ?? null,
        ], fn (?string $value) => $value !== null && $value !== '');
    }

    private function ticket(array $input): array
    {
        $data = $this->validated($input, [
            'title' => ['required', 'string', 'max:255'],
            'text' => ['required', 'string', 'max:20000'],
            'email' => ['nullable', 'email:rfc', 'max:254'],
            'name' => ['nullable', 'string', 'max:255'],
        ]);

        $ticket = [
            'subject' => $data['title'],
            'comment' => ['body' => $data['text']],
        ];

        if (($data['email'] ?? '') !== '') {
            $ticket['requester'] = [
                'email' => $data['email'],
                // Zendesk needs a name for someone it doesn't know yet.
                'name' => ($data['name'] ?? '') === '' ? $data['email'] : $data['name'],
            ];
        }

        return $ticket;
    }

    private function conversion(array $input): array
    {
        $url = ['required', 'url:https', 'max:4000'];

        $data = $this->validated($input, [
            'drawing_url' => $url,
            'result_url' => $url,
        ]);

        return [
            'activityId' => config('connectors.autocad_activity'),
            'arguments' => [
                'HostDwg' => ['url' => $data['drawing_url'], 'verb' => 'get'],
                'Result' => ['url' => $data['result_url'], 'verb' => 'put'],
            ],
        ];
    }

    public function normalize(ConnectorResponse $response): array
    {
        if (! $response->successful()) {
            throw new RuntimeException('Connector request failed.');
        }

        $data = $response->json();

        if ($this->provider() === 'autocad') {
            return [
                'id' => $this->required($data['id'] ?? null),
                'status' => $this->required($data['status'] ?? null),
            ];
        }

        return [
            'id' => $this->required($data['ticket']['id'] ?? $data['id'] ?? null),
            'success' => true,
        ];
    }
}
