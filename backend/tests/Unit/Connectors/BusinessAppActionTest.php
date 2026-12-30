<?php

namespace Tests\Unit\Connectors;

use App\Exceptions\Execution\NodeFailedException;
use App\Models\IntegrationConnection;
use App\Services\Automation\Http\UrlPolicy;
use App\Services\Connectors\Actions\BusinessAppAction;
use App\Services\Connectors\Actions\ClientAppAction;
use App\Services\Connectors\Actions\TallyAction;
use App\Services\Connectors\ConnectorRegistry;
use App\Services\Connectors\Http\ConnectorRequest;
use App\Services\Connectors\Http\ConnectorResponse;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class BusinessAppActionTest extends TestCase
{
    private const TOKEN = 'test-token-0123456789';

    private const DATASET = '11111111-2222-4333-8444-555555555555';

    private const CLIENT = ['client_id' => 'client-id-0123456789', 'client_secret' => 'client-secret-0123456789'];

    private const LOGIN = ['username' => 'ann', 'password' => 'p:ss word'];

    private const VOUCHER = [
        'date' => '2027-01-05', 'debit_ledger' => 'Cash', 'credit_ledger' => 'Asha & Sons', 'amount' => '1250.5',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        config(['automation.http.allowed_hosts' => ['tally.example.com']]);
    }

    private function connection(string $provider, ?array $settings = null): IntegrationConnection
    {
        return new IntegrationConnection([
            'provider' => $provider,
            'status' => 'active',
            'secrets' => match ($provider) {
                'figma' => ['token' => self::TOKEN],
                'salesforce' => ['site' => 'my-team.my.salesforce.com'] + self::CLIENT,
                'zendesk' => ['site' => 'my-team.zendesk.com'] + self::CLIENT,
                'autocad' => self::CLIENT,
                'zoho_cliq' => ['site' => 'cliq.zoho.in', 'token' => self::TOKEN],
                'sap' => ['site' => 'my1-api.s4hana.cloud.sap'] + self::LOGIN,
                'tally' => ['url' => 'https://tally.example.com/tally', 'company' => 'A & B Ltd'] + self::LOGIN,
                default => ['access_token' => self::TOKEN],
            },
            'settings' => $settings ?? ($provider === 'quickbooks' ? ['realm_id' => '9130347'] : []),
        ]);
    }

    private function request(string $key, array $parameters, array $input, ?array $settings = null): ConnectorRequest
    {
        $registry = new ConnectorRegistry;
        $action = $registry->resolve($key);

        return $this->allowed($action->prepare(
            $this->connection($action->provider(), $settings),
            $registry->validateParameters($action, $parameters),
            $input
        ));
    }

    /**
     * The check that ConnectorTransport does before it sends anything.
     */
    private function allowed(ConnectorRequest $request): ConnectorRequest
    {
        app(UrlPolicy::class)->host($request->url, $request->allowedHosts);

        foreach ($request->headers as $header) {
            $this->assertDoesNotMatchRegularExpression('/[\r\n]/', $header);
        }

        return $request;
    }

    #[DataProvider('requests')]
    public function test_request(
        string $key,
        array $parameters,
        array $input,
        string $url,
        ?array $body,
        ?string $header = 'Authorization: Bearer '.self::TOKEN
    ): void {
        $request = $this->request($key, $parameters, $input);

        $this->assertSame($body === null ? 'GET' : 'POST', $request->method);
        $this->assertSame($url, $request->url);
        $this->assertSame($body, $request->body === null ? null : json_decode($request->body, true));

        $header === null
            ? $this->assertStringNotContainsString('Authorization', implode($request->headers))
            : $this->assertContains($header, $request->headers);
    }

    public static function requests(): array
    {
        $power = 'https://api.powerbi.com/v1.0/myorg/';
        $books = 'https://quickbooks.api.intuit.com/v3/company/9130347/';
        $dataset = ['dataset_id' => self::DATASET];
        $projects = ['portal_id' => '12', 'project_id' => '34'];

        return [
            'figma' => [
                'figma.create_comment', ['file_key' => 'AbC1234567890'], ['text' => 'Nice'],
                'https://api.figma.com/v1/files/AbC1234567890/comments', ['message' => 'Nice'],
                'X-Figma-Token: '.self::TOKEN,
            ],
            'canva' => [
                'canva.create_design', ['type' => 'presentation'], ['title' => 'Plan'],
                'https://api.canva.com/rest/v1/designs',
                ['type' => 'type_and_asset', 'design_type' => ['type' => 'preset', 'name' => 'presentation'], 'title' => 'Plan'],
            ],
            'power bi rows' => [
                'powerbi.add_rows', $dataset + ['table' => 'My/Orders ?x'], ['rows' => [['Name' => 'Ann', 'Amount' => 5]]],
                "{$power}datasets/".self::DATASET.'/tables/My%2FOrders%20%3Fx/rows',
                ['rows' => [['Name' => 'Ann', 'Amount' => 5]]],
            ],
            'power bi refresh in a workspace' => [
                'powerbi.refresh_dataset', $dataset + ['workspace_id' => self::DATASET], [],
                "{$power}groups/".self::DATASET.'/datasets/'.self::DATASET.'/refreshes', ['notifyOption' => 'NoNotification'],
            ],
            'quickbooks customer' => [
                'quickbooks.create_customer', [], ['name' => 'Asha', 'email' => 'asha@example.com', 'phone' => ''],
                "{$books}customer?minorversion=75",
                ['DisplayName' => 'Asha', 'PrimaryEmailAddr' => ['Address' => 'asha@example.com']],
            ],
            'quickbooks invoice' => [
                'quickbooks.create_invoice', ['item_id' => '7'], ['customer_id' => 58, 'amount' => '99.5', 'text' => 'Help'],
                "{$books}invoice?minorversion=75",
                ['CustomerRef' => ['value' => '58'], 'Line' => [[
                    'Amount' => 99.5, 'DetailType' => 'SalesItemLineDetail', 'Description' => 'Help',
                    'SalesItemLineDetail' => ['ItemRef' => ['value' => '7']],
                ]]],
            ],
            'sap' => [
                'sap.list_records', ['service' => 'API_BUSINESS_PARTNER', 'entity' => 'A_BusinessPartner', 'fields' => 'A,B'], [],
                'https://my1-api.s4hana.cloud.sap/sap/opu/odata/sap/API_BUSINESS_PARTNER/A_BusinessPartner?%24top=20&%24format=json&%24select=A%2CB',
                null, 'Authorization: Basic '.base64_encode('ann:p:ss word'),
            ],
            'zoho cliq' => [
                'zoho_cliq.send_message', ['channel' => 'news'], ['text' => 'Hi'],
                'https://cliq.zoho.in/api/v2/channelsbyname/news/message?zapikey='.self::TOKEN, ['text' => 'Hi'], null,
            ],
            'zoho projects' => [
                'zoho_projects.create_task', $projects + ['tasklist_id' => '56'], ['title' => 'Call'],
                'https://projects.zoho.com/api/v3/portal/12/projects/34/tasks',
                ['name' => 'Call', 'description' => '', 'tasklist' => ['id' => '56']],
            ],
        ];
    }

    public function test_quickbooks_needs_its_company_and_can_use_the_sandbox(): void
    {
        config(['connectors.quickbooks_sandbox' => true]);
        $request = $this->request('quickbooks.create_customer', [], ['name' => 'Asha']);
        $this->assertStringStartsWith('https://sandbox-quickbooks.api.intuit.com/v3/', $request->url);

        $this->expectExceptionMessage('Invalid connector credential.');
        $this->request('quickbooks.create_customer', [], ['name' => 'Asha'], ['realm_id' => '1/../2']);
    }

    #[DataProvider('refused')]
    public function test_wrong_parameters_and_input_are_refused(string $key, array $parameters, array $input): void
    {
        $this->expectException(ValidationException::class);

        $this->request($key, $parameters, $input);
    }

    public static function refused(): array
    {
        $table = ['dataset_id' => self::DATASET, 'table' => 'T'];
        $sap = ['service' => 'API_X', 'entity' => 'A_X'];
        $projects = ['portal_id' => '12', 'project_id' => '34'];
        $lead = ['lastname' => 'Rao', 'company' => 'Example'];
        $drawing = ['drawing_url' => 'https://example.com/a.dwg', 'result_url' => 'https://example.com/a.pdf'];
        $receipt = ['voucher_type' => 'Receipt'];

        return [
            'figma link' => ['figma.create_comment', ['file_key' => 'a/../b1234567'], ['text' => 'x']],
            'canva type' => ['canva.create_design', ['type' => 'video'], ['title' => 'x']],
            'dataset' => ['powerbi.refresh_dataset', ['dataset_id' => '1'], []],
            'table that leaves its address' => ['powerbi.add_rows', ['table' => '..'] + $table, ['rows' => [['a' => 1]]]],
            'rows without names' => ['powerbi.add_rows', $table, ['rows' => [[1, 2]]]],
            'too many rows' => ['powerbi.add_rows', $table, ['rows' => array_fill(0, 101, ['a' => 1])]],
            'customer name' => ['quickbooks.create_customer', [], ['name' => 'a:b']],
            'invoice amount' => ['quickbooks.create_invoice', ['item_id' => '1'], ['customer_id' => '1', 'amount' => 0]],
            'sap service' => ['sap.list_records', ['service' => '../X'] + $sap, []],
            'sap fields' => ['sap.list_records', $sap + ['fields' => 'A&$filter=x'], []],
            'sap records' => ['sap.list_records', $sap + ['max_records' => 101], []],
            'cliq channel' => ['zoho_cliq.send_message', ['channel' => 'a/b'], ['text' => 'x']],
            'cliq text' => ['zoho_cliq.send_message', ['channel' => 'a'], ['text' => str_repeat('x', 5001)]],
            'project' => ['zoho_projects.create_task', ['project_id' => 'x'] + $projects, ['title' => 'x']],
            'task without title' => ['zoho_projects.create_task', $projects, []],
            'lead without company' => ['salesforce.create_lead', [], ['lastname' => 'Rao']],
            'lead email' => ['salesforce.create_lead', [], $lead + ['email' => 'x']],
            'ticket without text' => ['zendesk.create_ticket', [], ['title' => 'x']],
            'drawing address' => ['autocad.convert_to_pdf', [], ['drawing_url' => 'http://example.com/a.dwg'] + $drawing],
            'no result address' => ['autocad.convert_to_pdf', [], ['drawing_url' => 'https://example.com/a.dwg']],
            'conversion' => ['autocad.get_conversion', [], ['id' => '../x']],
            'voucher type' => ['tally.create_voucher', ['voucher_type' => 'Gift'], self::VOUCHER],
            'voucher date' => ['tally.create_voucher', $receipt, ['date' => '2027-02-30'] + self::VOUCHER],
            'voucher amount' => ['tally.create_voucher', $receipt, ['amount' => -1] + self::VOUCHER],
            'same ledger twice' => ['tally.create_voucher', $receipt, ['credit_ledger' => 'Cash'] + self::VOUCHER],
            'ledger name' => ['tally.create_ledger', ['group' => 'Sundry Debtors'], []],
        ];
    }

    #[DataProvider('clientRequests')]
    public function test_client_apps_get_a_token_and_then_do_their_work(
        string $key,
        array $input,
        string $tokenUrl,
        array $scope,
        string $url,
        ?array $body
    ): void {
        $action = new ClientAppAction($key);
        $connection = $this->connection($action->provider());

        $first = $this->allowed($action->prepare($connection, [], $input));
        parse_str($first->body, $form);
        $this->assertSame($tokenUrl, $first->url);
        $this->assertSame(['grant_type' => 'client_credentials'] + self::CLIENT + $scope, $form);

        $follow = fn (ConnectorRequest $sent, string $answer) => $action->followUp(
            $connection, [], $input, $sent, new ConnectorResponse(200, $answer)
        );

        $second = $this->allowed($follow($first, '{"access_token":"short!lived"}'));
        $this->assertSame([$body === null ? 'GET' : 'POST', $url], [$second->method, $second->url]);
        $this->assertSame($body, $second->body === null ? null : json_decode($second->body, true));
        $this->assertContains('Authorization: Bearer short!lived', $second->headers);
        $this->assertStringNotContainsString(self::CLIENT['client_secret'], $second->url.$second->body);
        $this->assertNull($follow($second, '{"id":"1"}'));

        $this->expectExceptionMessage('Invalid connector access token.');
        $follow($first, '{"access_token":"a\r\nX-Other: b"}');
    }

    public static function clientRequests(): array
    {
        $autocad = 'https://developer.api.autodesk.com/authentication/v2/token';
        $items = 'https://developer.api.autodesk.com/da/us-east/v3/workitems';
        $ticket = ['subject' => 'Late', 'comment' => ['body' => 'Where is it?']];

        return [
            'salesforce' => [
                'salesforce.create_lead', ['lastname' => 'Rao', 'company' => 'Example', 'email' => '', 'text' => 'Call'],
                'https://my-team.my.salesforce.com/services/oauth2/token', [],
                'https://my-team.my.salesforce.com/services/data/v65.0/sobjects/Lead',
                ['LastName' => 'Rao', 'Company' => 'Example', 'Description' => 'Call'],
            ],
            'zendesk' => [
                'zendesk.create_ticket', ['title' => 'Late', 'text' => 'Where is it?', 'email' => 'asha@example.com'],
                'https://my-team.zendesk.com/oauth/tokens', ['scope' => 'tickets:write'],
                'https://my-team.zendesk.com/api/v2/tickets',
                ['ticket' => $ticket + ['requester' => ['email' => 'asha@example.com', 'name' => 'asha@example.com']]],
            ],
            'zendesk without a requester' => [
                'zendesk.create_ticket', ['title' => 'Late', 'text' => 'Where is it?'],
                'https://my-team.zendesk.com/oauth/tokens', ['scope' => 'tickets:write'],
                'https://my-team.zendesk.com/api/v2/tickets', ['ticket' => $ticket],
            ],
            'autocad' => [
                'autocad.convert_to_pdf', ['drawing_url' => 'https://example.com/a.dwg', 'result_url' => 'https://example.com/up?x=1'],
                $autocad, ['scope' => 'code:all'], $items,
                ['activityId' => 'AutoCAD.PlotToPDF+prod', 'arguments' => [
                    'HostDwg' => ['url' => 'https://example.com/a.dwg', 'verb' => 'get'],
                    'Result' => ['url' => 'https://example.com/up?x=1', 'verb' => 'put'],
                ]],
            ],
            'autocad status' => ['autocad.get_conversion', ['id' => 'ab-12'], $autocad, ['scope' => 'code:all'], "{$items}/ab-12", null],
        ];
    }

    private function entry(string $key, array $parameters, array $input): \SimpleXMLElement
    {
        $request = $this->request($key, $parameters, $input);
        $this->assertSame('https://tally.example.com/tally', $request->url);
        $this->assertContains('Authorization: Basic '.base64_encode('ann:p:ss word'), $request->headers);

        $xml = simplexml_load_string($request->body);
        $this->assertSame('A & B Ltd', (string) $xml->BODY->DESC->STATICVARIABLES->SVCURRENTCOMPANY);

        return $xml->BODY->DATA->TALLYMESSAGE;
    }

    public function test_tally_ledger_cannot_add_xml_of_its_own(): void
    {
        $name = "\"<X>&'\x00";
        $ledger = $this->entry('tally.create_ledger', ['group' => 'Sundry Debtors'], ['name' => $name, 'email' => 'asha@example.com'])->LEDGER;

        $this->assertSame("\"<X>&'", (string) $ledger->NAME);
        $this->assertSame("\"<X>&'", (string) $ledger['NAME']);
        $this->assertSame(['Sundry Debtors', 'asha@example.com'], [(string) $ledger->PARENT, (string) $ledger->EMAIL]);
    }

    public function test_tally_voucher_is_balanced(): void
    {
        $voucher = $this->entry('tally.create_voucher', ['voucher_type' => 'Receipt'], self::VOUCHER)->VOUCHER;
        $lines = $voucher->{'ALLLEDGERENTRIES.LIST'};

        $this->assertSame(['20270105', 'Receipt'], [(string) $voucher->DATE, (string) $voucher->VOUCHERTYPENAME]);
        $this->assertSame(['Cash', 'Yes', '-1250.50'], [(string) $lines[0]->LEDGERNAME, (string) $lines[0]->ISDEEMEDPOSITIVE, (string) $lines[0]->AMOUNT]);
        $this->assertSame(['Asha & Sons', 'No', '1250.50'], [(string) $lines[1]->LEDGERNAME, (string) $lines[1]->ISDEEMEDPOSITIVE, (string) $lines[1]->AMOUNT]);
    }

    public function test_tally_host_must_be_allowed(): void
    {
        config(['automation.http.allowed_hosts' => []]);

        $this->expectException(ValidationException::class);
        $this->request('tally.create_ledger', ['group' => 'x'], ['name' => 'x']);
    }

    public function test_tally_says_why_it_refused_an_entry(): void
    {
        $action = new TallyAction('tally.create_ledger');
        $answer = fn (string $body) => $action->normalize(new ConnectorResponse(200, "<RESPONSE>{$body}</RESPONSE>"));

        $this->assertSame(['success' => true], $answer('<CREATED>1</CREATED><ALTERED>0</ALTERED><ERRORS>0</ERRORS>'));
        $this->assertSame(['success' => true], $answer('<CREATED>0</CREATED><ALTERED>1</ALTERED>'));

        foreach ([
            "<LINEERROR>Group &apos;x&apos;\n does not exist!</LINEERROR><ERRORS>1</ERRORS>" => "TallyPrime refused the entry: Group 'x' does not exist!",
            '<CREATED>0</CREATED><ERRORS>1</ERRORS>' => 'TallyPrime refused the entry.',
        ] as $body => $message) {
            try {
                $answer($body);
                $this->fail('A refused entry was accepted.');
            } catch (NodeFailedException $exception) {
                $this->assertSame($message, $exception->getMessage());
            }
        }
    }

    #[DataProvider('results')]
    public function test_result(string $key, string $answer, array $result): void
    {
        $this->assertSame($result, (new ConnectorRegistry)->resolve($key)->normalize(new ConnectorResponse(200, $answer)));
    }

    public static function results(): array
    {
        $done = ['success' => true];

        return [
            ['figma.create_comment', '{"id":"1"}', ['id' => '1'] + $done],
            ['canva.create_design', '{"design":{"id":"D1","urls":{"edit_url":"https://www.canva.com/d/1"}}}', ['id' => 'D1', 'url' => 'https://www.canva.com/d/1'] + $done],
            ['powerbi.add_rows', '', $done],
            ['powerbi.refresh_dataset', '', $done],
            ['quickbooks.create_customer', '{"Customer":{"Id":"58"}}', ['id' => '58'] + $done],
            ['quickbooks.create_invoice', '{"Invoice":{"Id":"9","DocNumber":"1042"}}', ['id' => '9', 'number' => '1042'] + $done],
            ['sap.list_records', '{"d":{"results":[{"__metadata":{"uri":"x"},"Name":"Ann","to_Address":{"a":1}}]}}', ['records' => [['Name' => 'Ann']]]],
            ['sap.list_records', '{"d":{"results":[]}}', ['records' => []]],
            ['zoho_cliq.send_message', '', $done],
            ['zoho_projects.create_task', '{"id":"77"}', ['id' => '77'] + $done],
            ['zoho_projects.create_task', '{"tasks":[{"id":78}]}', ['id' => 78] + $done],
            ['salesforce.create_lead', '{"id":"00Q1","success":true}', ['id' => '00Q1'] + $done],
            ['zendesk.create_ticket', '{"ticket":{"id":35}}', ['id' => 35] + $done],
            ['autocad.convert_to_pdf', '{"id":"w1","status":"pending"}', ['id' => 'w1', 'status' => 'pending']],
            ['autocad.get_conversion', '{"id":"w1","status":"success"}', ['id' => 'w1', 'status' => 'success']],
        ];
    }

    public function test_an_answer_without_a_confirmation_is_not_a_success(): void
    {
        foreach (array_keys(BusinessAppAction::ACTIONS + ClientAppAction::ACTIONS + TallyAction::ACTIONS) as $key) {
            $action = (new ConnectorRegistry)->resolve($key);

            try {
                $action->normalize(new ConnectorResponse(500, '{}'));
                $this->fail("{$key} was accepted.");
            } catch (RuntimeException $exception) {
                $this->assertSame('Connector request failed.', $exception->getMessage());
            }

            // These confirm with the status alone.
            if (in_array($action->provider(), ['powerbi', 'zoho_cliq'], true)) {
                continue;
            }

            try {
                $action->normalize(new ConnectorResponse(200, '{}'));
                $this->fail("{$key} was accepted.");
            } catch (RuntimeException $exception) {
                $this->assertSame('Connector confirmation is incomplete.', $exception->getMessage());
            }
        }
    }
}
