<?php

namespace App\Services\Connectors\Actions;

use App\Exceptions\Execution\NodeFailedException;
use App\Services\Automation\Http\UrlPolicy;
use App\Services\Connectors\Http\ConnectorRequest;
use App\Services\Connectors\Http\ConnectorResponse;
use RuntimeException;

/**
 * TallyPrime runs on a computer of the user and takes XML. It has no password
 * of its own, so it is reached through an HTTPS address that asks for one.
 */
class TallyAction extends AppAction
{
    public const ACTIONS = [
        'tally.create_ledger' => 'Create ledger',
        'tally.create_voucher' => 'Create voucher',
    ];

    public function rules(): array
    {
        return $this->action === 'tally.create_ledger'
            ? ['group' => ['required', 'string', 'max:100']]
            : ['voucher_type' => ['required', 'in:Sales,Purchase,Receipt,Payment,Journal,Contra']];
    }

    public function example(): array
    {
        return $this->action === 'tally.create_ledger'
            ? ['group' => 'Sundry Debtors']
            : ['voucher_type' => 'Receipt'];
    }

    protected function request(
        #[\SensitiveParameter]
        array $secrets,
        array $parameters,
        array $input
    ): ConnectorRequest {
        [$type, $entry] = $this->action === 'tally.create_ledger'
            ? ['All Masters', $this->ledger($parameters, $input)]
            : ['Vouchers', $this->voucher($parameters, $input)];

        $company = $this->xml($secrets['company']);

        return new ConnectorRequest(
            'POST',
            $secrets['url'],
            // Only a host that the administrator allows.
            [app(UrlPolicy::class)->host($secrets['url'])],
            [
                $this->basic($secrets['username'], $secrets['password']),
                'Content-Type: text/xml; charset=utf-8',
            ],
            '<ENVELOPE><HEADER><VERSION>1</VERSION><TALLYREQUEST>Import</TALLYREQUEST>'
                ."<TYPE>Data</TYPE><ID>{$type}</ID></HEADER><BODY><DESC><STATICVARIABLES>"
                ."<SVCURRENTCOMPANY>{$company}</SVCURRENTCOMPANY></STATICVARIABLES></DESC>"
                ."<DATA><TALLYMESSAGE xmlns:UDF=\"TallyUDF\">{$entry}</TALLYMESSAGE></DATA></BODY></ENVELOPE>"
        );
    }

    private function ledger(array $parameters, array $input): string
    {
        $data = $this->validated($input, [
            'name' => ['required', 'string', 'max:100'],
            'email' => ['nullable', 'email:rfc', 'max:254'],
        ]);

        $name = $this->xml($data['name']);
        $email = ($data['email'] ?? '') === ''
            ? ''
            : "<EMAIL>{$this->xml($data['email'])}</EMAIL>";

        return "<LEDGER NAME=\"{$name}\" ACTION=\"Create\"><NAME>{$name}</NAME>"
            ."<PARENT>{$this->xml($parameters['group'])}</PARENT>{$email}</LEDGER>";
    }

    private function voucher(array $parameters, array $input): string
    {
        $data = $this->validated($input, [
            'date' => ['required', 'date_format:Y-m-d'],
            'debit_ledger' => ['required', 'string', 'max:100'],
            'credit_ledger' => ['required', 'string', 'max:100', 'different:debit_ledger'],
            'amount' => ['required', 'numeric', 'gt:0', 'max:999999999999'],
            'text' => ['nullable', 'string', 'max:2000'],
        ]);

        $amount = number_format((float) $data['amount'], 2, '.', '');
        $type = $parameters['voucher_type'];

        // In Tally, a debit is a negative amount.
        $entry = fn (string $ledger, string $positive, string $value) => '<ALLLEDGERENTRIES.LIST>'
            ."<LEDGERNAME>{$this->xml($ledger)}</LEDGERNAME>"
            ."<ISDEEMEDPOSITIVE>{$positive}</ISDEEMEDPOSITIVE><AMOUNT>{$value}</AMOUNT>"
            .'</ALLLEDGERENTRIES.LIST>';

        return "<VOUCHER VCHTYPE=\"{$type}\" ACTION=\"Create\">"
            .'<DATE>'.str_replace('-', '', $data['date']).'</DATE>'
            ."<VOUCHERTYPENAME>{$type}</VOUCHERTYPENAME>"
            ."<NARRATION>{$this->xml($data['text'] ?? '')}</NARRATION>"
            .$entry($data['debit_ledger'], 'Yes', "-{$amount}")
            .$entry($data['credit_ledger'], 'No', $amount)
            .'</VOUCHER>';
    }

    private function xml(string $value): string
    {
        // Removes what XML can't hold, such as a zero byte.
        return htmlspecialchars(
            preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $value) ?? '',
            ENT_XML1 | ENT_QUOTES,
            'UTF-8'
        );
    }

    public function normalize(ConnectorResponse $response): array
    {
        if (! $response->successful()) {
            throw new RuntimeException('Connector request failed.');
        }

        // Read as text, since a parser could follow links in the answer.
        $count = fn (string $tag) => preg_match("~<{$tag}>\s*(\d+)\s*</{$tag}>~", $response->body, $match)
            ? (int) $match[1]
            : 0;

        if (preg_match('~<LINEERROR>(.*?)</LINEERROR>~s', $response->body, $match)) {
            $reason = mb_substr(trim(preg_replace(
                '/\s+/',
                ' ',
                html_entity_decode($match[1], ENT_XML1 | ENT_QUOTES, 'UTF-8')
            )), 0, 200);

            throw new NodeFailedException("TallyPrime refused the entry: {$reason}");
        }

        if ($count('ERRORS') > 0) {
            throw new NodeFailedException('TallyPrime refused the entry.');
        }

        // An existing ledger is changed instead of added.
        if ($count('CREATED') + $count('ALTERED') < 1) {
            throw new RuntimeException('Connector confirmation is incomplete.');
        }

        return ['success' => true];
    }
}
