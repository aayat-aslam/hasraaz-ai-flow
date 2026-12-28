<?php

namespace App\Services\Automation\Http;

use App\Exceptions\Execution\NodeFailedException;
use RuntimeException;

class HttpTransport
{
    public function __construct(
        private readonly UrlPolicy $policy
    ) {
    }

    /**
     * Throws NodeFailedException only when nothing was sent. After any
     * other exception, the request may have reached the destination.
     */
    public function send(
        array $configuration,
        mixed $input,
        string $idempotencyKey
    ): array {
        $url = $configuration['url'];

        $method = $configuration['method'];

        // Revalidate at the time of execution.
        $host = $this->policy->host($url);

        $ip = $this->policy->resolvePublicIpv4($host);

        $payload = null;

        if ($method !== 'GET') {

            $payload = json_encode(
                $input,
                JSON_THROW_ON_ERROR
            );

            if (
                strlen($payload) >
                config('automation.http.max_request_bytes')
            ) {
                throw new NodeFailedException(
                    'HTTP request body is too large.'
                );
            }
        }

        $body = '';

        $headerBytes = 0;

        $headers = [
            'Accept: application/json',
            'Content-Type: application/json',
            'Idempotency-Key: ' . $idempotencyKey,
            'Expect:',
        ];

        $curl = curl_init();

        if ($curl === false) {
            throw new NodeFailedException(
                'HTTP initialization failed.'
            );
        }

        try {

            $options = [

                CURLOPT_URL => $url,

                CURLOPT_CUSTOMREQUEST => $method,

                CURLOPT_HTTPHEADER => $headers,

                CURLOPT_RESOLVE => [
                    "{$host}:443:{$ip}",
                ],

                CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4,

                CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,

                CURLOPT_FOLLOWLOCATION => false,

                CURLOPT_MAXREDIRS => 0,

                CURLOPT_PROXY => '',

                CURLOPT_NOPROXY => '*',

                CURLOPT_SSL_VERIFYPEER => true,

                CURLOPT_SSL_VERIFYHOST => 2,

                CURLOPT_FRESH_CONNECT => true,

                CURLOPT_FORBID_REUSE => true,

                CURLOPT_HTTP_VERSION =>
                    CURL_HTTP_VERSION_1_1,

                CURLOPT_CONNECTTIMEOUT =>
                    config('automation.http.connect_timeout'),

                CURLOPT_TIMEOUT =>
                    config('automation.http.timeout'),

                CURLOPT_NOSIGNAL => true,

                CURLOPT_HEADERFUNCTION =>
                    static function (
                        $handle,
                        string $chunk
                    ) use (&$headerBytes): int {

                        $headerBytes += strlen($chunk);

                        if (
                            $headerBytes >
                            config('automation.http.max_header_bytes')
                        ) {
                            return 0;
                        }

                        return strlen($chunk);
                    },

                CURLOPT_WRITEFUNCTION =>
                    static function (
                        $handle,
                        string $chunk
                    ) use (&$body): int {

                        if (
                            strlen($body) + strlen($chunk) >
                            config('automation.http.max_response_bytes')
                        ) {
                            return 0;
                        }

                        $body .= $chunk;

                        return strlen($chunk);
                    },
            ];

            if ($payload !== null) {
                $options[CURLOPT_POSTFIELDS] = $payload;
            }

            if (!curl_setopt_array($curl, $options)) {

                throw new NodeFailedException(
                    'HTTP security options could not be applied.'
                );
            }

            $success = curl_exec($curl);

            if ($success === false) {

                // Do not expose raw cURL errors to tenants.
                throw new RuntimeException(
                    'External HTTP outcome could not be confirmed.'
                );
            }

            $connectedIp = curl_getinfo(
                $curl,
                CURLINFO_PRIMARY_IP
            );

            if ($connectedIp !== $ip) {

                throw new RuntimeException(
                    'Unexpected HTTP connection destination.'
                );
            }

            $status = (int) curl_getinfo(
                $curl,
                CURLINFO_RESPONSE_CODE
            );

            if ($status < 200 || $status >= 300) {

                return [
                    'status' => $status,
                    'body' => null,
                ];
            }

            $decoded = $body === ''
                ? null
                : json_decode(
                    $body,
                    true,
                    64,
                    JSON_THROW_ON_ERROR
                );

            $result = [
                'status' => $status,
                'body' => $decoded,
            ];

            if (
                strlen(json_encode(
                    $result,
                    JSON_THROW_ON_ERROR
                )) > 60000
            ) {
                throw new RuntimeException(
                    'HTTP result exceeds the node payload limit.'
                );
            }

            return $result;

        } finally {

            curl_close($curl);
        }
    }
}
