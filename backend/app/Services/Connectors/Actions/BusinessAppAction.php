<?php

namespace App\Services\Connectors\Actions;

use App\Services\Connectors\Http\ConnectorRequest;
use App\Services\Connectors\Http\ConnectorResponse;
use Closure;
use RuntimeException;

/**
 * Design, accounting and office apps that need one request for each action.
 */
class BusinessAppAction extends AppAction
{
    public const ACTIONS = [
        'figma.create_comment' => 'Comment on Figma file',
        'canva.create_design' => 'Create Canva design',
        'powerbi.add_rows' => 'Add rows to dataset',
        'powerbi.refresh_dataset' => 'Refresh dataset',
        'quickbooks.create_customer' => 'Create customer',
        'quickbooks.create_invoice' => 'Create invoice',
        'sap.list_records' => 'Read SAP records',
        'zoho_cliq.send_message' => 'Send Zoho Cliq message',
        'zoho_projects.create_task' => 'Create Zoho Projects task',
    ];

    private const ID = 'regex:/^[0-9]{1,30}$/D';

    public function rules(): array
    {
        $dataset = [
            'dataset_id' => ['required', 'uuid'],
            'workspace_id' => ['sometimes', 'uuid'],
        ];

        return match ($this->action) {
            'figma.create_comment' => [
                'file_key' => ['required', 'string', 'regex:/^[A-Za-z0-9]{10,60}$/D'],
            ],
            'canva.create_design' => [
                'type' => ['required', 'in:doc,email,presentation,whiteboard'],
            ],
            'powerbi.add_rows' => $dataset + [
                // "." and ".." would point to another address.
                'table' => ['required', 'string', 'max:255', 'not_regex:/^\.{1,2}$/D'],
            ],
            'powerbi.refresh_dataset' => $dataset,
            'quickbooks.create_invoice' => ['item_id' => ['required', self::ID]],
            'sap.list_records' => [
                'service' => ['required', 'string', 'regex:/^[A-Z0-9_]{1,60}$/D'],
                'entity' => ['required', 'string', 'regex:/^[A-Za-z0-9_]{1,80}$/D'],
                'fields' => ['sometimes', 'string', 'max:1000', 'regex:/^[A-Za-z0-9_]+(,[A-Za-z0-9_]+)*$/D'],
                'max_records' => ['sometimes', 'integer', 'between:1,100'],
            ],
            'zoho_cliq.send_message' => [
                'channel' => ['required', 'string', 'regex:/^[A-Za-z0-9_-]{1,100}$/D'],
            ],
            'zoho_projects.create_task' => [
                'portal_id' => ['required', self::ID],
                'project_id' => ['required', self::ID],
                'tasklist_id' => ['sometimes', self::ID],
            ],
            default => [],
        };
    }

    public function example(): array
    {
        return match ($this->action) {
            'figma.create_comment' => ['file_key' => 'FILE_KEY'],
            'canva.create_design' => ['type' => 'presentation'],
            'powerbi.add_rows' => ['dataset_id' => 'DATASET_ID', 'table' => 'Orders'],
            'powerbi.refresh_dataset' => ['dataset_id' => 'DATASET_ID'],
            'quickbooks.create_invoice' => ['item_id' => '1'],
            'sap.list_records' => [
                'service' => 'API_BUSINESS_PARTNER',
                'entity' => 'A_BusinessPartner',
                'fields' => 'BusinessPartner,BusinessPartnerFullName',
                'max_records' => 20,
            ],
            'zoho_cliq.send_message' => ['channel' => 'announcements'],
            'zoho_projects.create_task' => [
                'portal_id' => 'PORTAL_ID',
                'project_id' => 'PROJECT_ID',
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
        return match ($this->provider()) {
            'figma' => $this->figma($secrets, $parameters, $input),
            'canva' => $this->canva($secrets, $parameters, $input),
            'powerbi' => $this->powerbi($secrets, $parameters, $input),
            'quickbooks' => $this->quickbooks($secrets, $parameters, $input),
            'sap' => $this->sap($secrets, $parameters),
            'zoho_cliq' => $this->cliq($secrets, $parameters, $input),
            'zoho_projects' => $this->projects($secrets, $parameters, $input),
        };
    }

    private function figma(
        #[\SensitiveParameter]
        array $secrets,
        array $parameters,
        array $input
    ): ConnectorRequest {
        return ConnectorRequest::json(
            'POST',
            "https://api.figma.com/v1/files/{$parameters['file_key']}/comments",
            ['api.figma.com'],
            ["X-Figma-Token: {$secrets['token']}"],
            ['message' => $this->validated($input, [
                'text' => ['required', 'string', 'max:5000'],
            ])['text']]
        );
    }

    private function canva(
        #[\SensitiveParameter]
        array $secrets,
        array $parameters,
        array $input
    ): ConnectorRequest {
        return ConnectorRequest::json(
            'POST',
            'https://api.canva.com/rest/v1/designs',
            ['api.canva.com'],
            [$this->bearer($secrets)],
            [
                'type' => 'type_and_asset',
                'design_type' => ['type' => 'preset', 'name' => $parameters['type']],
                'title' => $this->validated($input, [
                    'title' => ['required', 'string', 'max:255'],
                ])['title'],
            ]
        );
    }

    private function powerbi(
        #[\SensitiveParameter]
        array $secrets,
        array $parameters,
        array $input
    ): ConnectorRequest {
        $url = 'https://api.powerbi.com/v1.0/myorg/'
            .(isset($parameters['workspace_id']) ? "groups/{$parameters['workspace_id']}/" : '')
            ."datasets/{$parameters['dataset_id']}/";

        if ($this->action === 'powerbi.refresh_dataset') {
            $url .= 'refreshes';
            $body = ['notifyOption' => 'NoNotification'];
        } else {
            $url .= 'tables/'.rawurlencode($parameters['table']).'/rows';
            $body = $this->validated($input, [
                'rows' => ['required', 'list', 'max:100'],
                'rows.*' => [
                    'required',
                    'array',
                    'max:75',
                    function (string $attribute, mixed $value, Closure $fail) {
                        if (is_array($value) && array_is_list($value)) {
                            $fail('Each of the rows must give its values the names of their columns.');
                        }
                    },
                ],
            ]);
        }

        return ConnectorRequest::json(
            'POST',
            $url,
            ['api.powerbi.com'],
            [$this->bearer($secrets)],
            $body
        );
    }

    private function quickbooks(
        #[\SensitiveParameter]
        array $secrets,
        array $parameters,
        array $input
    ): ConnectorRequest {
        $company = $secrets['realm_id'] ?? '';

        if (! is_string($company) || ! preg_match('/^[0-9]{5,30}$/D', $company)) {
            throw new RuntimeException('Invalid connector credential.');
        }

        if ($this->action === 'quickbooks.create_customer') {
            $data = $this->validated($input, [
                // QuickBooks does not take these characters in a name.
                'name' => ['required', 'string', 'max:500', 'not_regex:/[:\t\r\n]/'],
                'email' => ['nullable', 'email:rfc', 'max:100'],
                'phone' => ['nullable', 'string', 'max:30'],
            ]);

            $path = 'customer';
            $body = ['DisplayName' => $data['name']]
                + (($data['email'] ?? '') === '' ? [] : ['PrimaryEmailAddr' => ['Address' => $data['email']]])
                + (($data['phone'] ?? '') === '' ? [] : ['PrimaryPhone' => ['FreeFormNumber' => $data['phone']]]);
        } else {
            $data = $this->validated($input, [
                'customer_id' => ['required', self::ID],
                'amount' => ['required', 'numeric', 'gt:0', 'max:9999999999'],
                'text' => ['nullable', 'string', 'max:4000'],
            ]);

            $path = 'invoice';
            $body = [
                'CustomerRef' => ['value' => (string) $data['customer_id']],
                'Line' => [[
                    'Amount' => round((float) $data['amount'], 2),
                    'DetailType' => 'SalesItemLineDetail',
                    'Description' => $data['text'] ?? '',
                    'SalesItemLineDetail' => [
                        'ItemRef' => ['value' => (string) $parameters['item_id']],
                    ],
                ]],
            ];
        }

        $host = config('connectors.quickbooks_sandbox')
            ? 'sandbox-quickbooks.api.intuit.com'
            : 'quickbooks.api.intuit.com';

        return ConnectorRequest::json(
            'POST',
            "https://{$host}/v3/company/{$company}/{$path}?minorversion="
                .config('connectors.versions.quickbooks'),
            [$host],
            [$this->bearer($secrets)],
            $body
        );
    }

    private function sap(
        #[\SensitiveParameter]
        array $secrets,
        array $parameters
    ): ConnectorRequest {
        $query = ['$top' => (int) ($parameters['max_records'] ?? 20), '$format' => 'json']
            + (isset($parameters['fields']) ? ['$select' => $parameters['fields']] : []);

        return ConnectorRequest::json(
            'GET',
            "https://{$secrets['site']}/sap/opu/odata/sap/{$parameters['service']}/{$parameters['entity']}?"
                .http_build_query($query, '', '&', PHP_QUERY_RFC3986),
            [$secrets['site']],
            [$this->basic($secrets['username'], $secrets['password'])],
            null
        );
    }

    private function cliq(
        #[\SensitiveParameter]
        array $secrets,
        array $parameters,
        array $input
    ): ConnectorRequest {
        return ConnectorRequest::json(
            'POST',
            "https://{$secrets['site']}/api/v2/channelsbyname/{$parameters['channel']}/message?zapikey={$secrets['token']}",
            [$secrets['site']],
            [],
            ['text' => $this->validated($input, [
                'text' => ['required', 'string', 'max:5000'],
            ])['text']]
        );
    }

    private function projects(
        #[\SensitiveParameter]
        array $secrets,
        array $parameters,
        array $input
    ): ConnectorRequest {
        $data = $this->validated($input, [
            'title' => ['required', 'string', 'max:1000'],
            'text' => ['nullable', 'string', 'max:20000'],
        ]);

        $host = 'projects.'.config('connectors.zoho_domain');

        return ConnectorRequest::json(
            'POST',
            "https://{$host}/api/v3/portal/{$parameters['portal_id']}/projects/{$parameters['project_id']}/tasks",
            [$host],
            [$this->bearer($secrets)],
            ['name' => $data['title'], 'description' => $data['text'] ?? '']
                + (isset($parameters['tasklist_id'])
                    ? ['tasklist' => ['id' => (string) $parameters['tasklist_id']]]
                    : [])
        );
    }

    public function normalize(ConnectorResponse $response): array
    {
        if (! $response->successful()) {
            throw new RuntimeException('Connector request failed.');
        }

        // These confirm with the status alone.
        if (in_array($this->provider(), ['powerbi', 'zoho_cliq'], true)) {
            return ['success' => true];
        }

        $data = $response->json();

        if ($this->action === 'sap.list_records') {
            return ['records' => $this->records($data)];
        }

        $result = ['id' => $this->required(match ($this->action) {
            'canva.create_design' => $data['design']['id'] ?? null,
            'quickbooks.create_customer' => $data['Customer']['Id'] ?? null,
            'quickbooks.create_invoice' => $data['Invoice']['Id'] ?? null,
            'zoho_projects.create_task' => $data['id'] ?? $data['tasks'][0]['id'] ?? null,
            default => $data['id'] ?? null,
        })];

        if ($this->action === 'canva.create_design') {
            $result['url'] = $data['design']['urls']['edit_url'] ?? null;
        }

        if ($this->action === 'quickbooks.create_invoice') {
            $result['number'] = $data['Invoice']['DocNumber'] ?? null;
        }

        return $result + ['success' => true];
    }

    /**
     * Without what SAP adds to each record for its own use.
     */
    private function records(array $data): array
    {
        $records = $data['d']['results'] ?? null;

        if (! is_array($records)) {
            throw new RuntimeException('Connector confirmation is incomplete.');
        }

        return array_map(
            fn (array $record) => array_filter(
                $record,
                fn (mixed $value) => ! is_array($value)
            ),
            array_values($records)
        );
    }
}
