<?php

namespace App\Services\Connectors\Http;

final readonly class ConnectorRequest
{
    public function __construct(

        public string $method,

        public string $url,

        public array $allowedHosts,

        #[\SensitiveParameter]
        public array $headers = [],

        #[\SensitiveParameter]
        public ?string $body = null,

        public bool $oauth = false,

    ) {}

    public static function json(
        string $method,
        string $url,
        array $hosts,
        array $headers,
        mixed $body
    ): self {
        return new self(

            $method,

            $url,

            $hosts,

            [
                ...$headers,
                'Content-Type: application/json',
                'Accept: application/json',
            ],

            $method === 'GET'
                ? null
                : json_encode(
                    $body,
                    JSON_THROW_ON_ERROR
                )
        );
    }

    public static function form(
        string $url,
        array $hosts,
        array $headers,
        array $fields
    ): self {
        return new self(

            'POST',

            $url,

            $hosts,

            [
                ...$headers,
                'Content-Type: application/x-www-form-urlencoded',
                'Accept: application/json',
            ],

            http_build_query(
                $fields,
                '',
                '&',
                PHP_QUERY_RFC3986
            ),

            true
        );
    }
}
