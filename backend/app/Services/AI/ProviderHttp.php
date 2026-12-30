<?php

namespace App\Services\AI;

use App\Exceptions\AI\ProviderRequestException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

class ProviderHttp
{
    public function post(
        string $url,

        #[\SensitiveParameter]
        array $headers,

        array $body,

        ?int $timeout = null
    ): array {
        try {
            $response = Http::acceptJson()
                ->asJson()

                ->withHeaders($headers)

                ->withOptions([
                    'allow_redirects' => false,
                ])

                ->connectTimeout(
                    config('ai.connect_timeout')
                )

                ->timeout(
                    $timeout ?? config('ai.http_timeout')
                )

                ->post($url, $body);

        } catch (ConnectionException $exception) {
            throw new ProviderRequestException(
                'unknown',
                'provider_connection_interrupted'
            );
        }

        if (! $response->successful()) {
            $status = $response->status();

            $outcome = in_array(
                $status,
                [400, 401, 402, 403, 404, 422, 429],
                true
            ) ? 'rejected' : 'unknown';

            throw new ProviderRequestException(
                $outcome,
                "provider_http_{$status}",
                $this->retryAfter($response)
            );
        }

        $data = $response->json();

        if (! is_array($data)) {
            throw new ProviderRequestException(
                'unknown',
                'invalid_provider_response'
            );
        }

        return $data;
    }

    private function retryAfter(Response $response): ?int
    {
        $seconds = $response->header('Retry-After');

        return is_numeric($seconds)
            ? max(1, min(300, (int) ceil((float) $seconds)))
            : null;
    }
}
