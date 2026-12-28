<?php

namespace App\Services\Connectors\Http;

use App\Exceptions\Execution\NodeFailedException;
use App\Services\Automation\Http\UrlPolicy;
use RuntimeException;

class ConnectorTransport
{
    public function __construct(
        private readonly UrlPolicy $policy
    ) {
    }

    public function send(
        #[\SensitiveParameter]
        ConnectorRequest $request
    ): ConnectorResponse {

        $host = $this->policy->host(
            $request->url,
            $request->allowedHosts
        );

        $ip = $this->policy
            ->resolvePublicIpv4($host);

        if (
            !in_array(
                $request->method,
                ['GET', 'POST', 'PUT', 'PATCH', 'DELETE'],
                true
            )
            || strlen($request->body ?? '') >
            config('connectors.http.max_request_bytes')
        ) {
            throw new NodeFailedException(
                'The connector request is invalid or too large.'
            );
        }

        foreach ($request->headers as $header) {

            if (
                !is_string($header)
                || preg_match('/[\r\n\x00]/', $header)
            ) {
                throw new NodeFailedException(
                    'Invalid connector request header.'
                );
            }
        }

        $responseBody = '';

        $headerBytes = 0;

        $curl = curl_init();

        if ($curl === false) {

            throw new RuntimeException(
                'Connector initialization failed.'
            );
        }

        try {

            $options = [

                CURLOPT_URL => $request->url,

                CURLOPT_CUSTOMREQUEST => $request->method,

                CURLOPT_HTTPHEADER => [
                    ...$request->headers,
                    'Expect:',
                ],

                CURLOPT_RESOLVE => [
                    "{$host}:443:{$ip}",
                ],

                CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4,

                CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,

                CURLOPT_PROXY => '',

                CURLOPT_NOPROXY => '*',

                CURLOPT_FOLLOWLOCATION => false,

                CURLOPT_MAXREDIRS => 0,

                CURLOPT_SSL_VERIFYPEER => true,

                CURLOPT_SSL_VERIFYHOST => 2,

                CURLOPT_FRESH_CONNECT => true,

                CURLOPT_FORBID_REUSE => true,

                CURLOPT_HTTP_VERSION =>
                    CURL_HTTP_VERSION_1_1,

                CURLOPT_CONNECTTIMEOUT =>
                    config('connectors.http.connect_timeout'),

                CURLOPT_TIMEOUT =>
                    $request->oauth
                        ? config('connectors.http.oauth_timeout')
                        : config('connectors.http.timeout'),

                CURLOPT_NOSIGNAL => true,

                CURLOPT_HEADERFUNCTION =>
                    static function (
                        $handle,
                        string $chunk
                    ) use (&$headerBytes): int {

                        $headerBytes += strlen($chunk);

                        if (
                            $headerBytes >
                            config('connectors.http.max_header_bytes')
                        ) {
                            return 0;
                        }

                        return strlen($chunk);
                    },

                CURLOPT_WRITEFUNCTION =>
                    static function (
                        $handle,
                        string $chunk
                    ) use (&$responseBody): int {

                        if (
                            strlen($responseBody) + strlen($chunk) >
                            config('connectors.http.max_response_bytes')
                        ) {
                            return 0;
                        }

                        $responseBody .= $chunk;

                        return strlen($chunk);
                    },
            ];

            if ($request->body !== null) {

                $options[CURLOPT_POSTFIELDS] =
                    $request->body;
            }

            if (!curl_setopt_array($curl, $options)) {

                throw new RuntimeException(
                    'Connector security configuration failed.'
                );
            }

            if (curl_exec($curl) === false) {

                throw new RuntimeException(
                    'External connector outcome is unknown.'
                );
            }

            if (
                curl_getinfo(
                    $curl,
                    CURLINFO_PRIMARY_IP
                ) !== $ip
            ) {
                throw new RuntimeException(
                    'Unexpected connector destination.'
                );
            }

            return new ConnectorResponse(

                (int) curl_getinfo(
                    $curl,
                    CURLINFO_RESPONSE_CODE
                ),

                $responseBody
            );

        } finally {

            curl_close($curl);
        }
    }
}
