<?php

namespace App\Services\Connectors\Http;

use RuntimeException;

final readonly class ConnectorResponse
{
    public function __construct(

        public int $status,

        #[\SensitiveParameter]
        public string $body,

    ) {
    }

    public function successful(): bool
    {
        return $this->status >= 200
            && $this->status < 300;
    }

    public function json(): array
    {
        try {

            $decoded = json_decode(
                $this->body,
                true,
                64,
                JSON_THROW_ON_ERROR
            );

        } catch (\JsonException) {

            throw new RuntimeException(
                'Invalid connector response.'
            );
        }

        if (!is_array($decoded)) {

            throw new RuntimeException(
                'Unexpected connector response.'
            );
        }

        return $decoded;
    }
}
