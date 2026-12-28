<?php

namespace App\Contracts\Connectors;

use App\Models\IntegrationConnection;
use App\Services\Connectors\Http\ConnectorRequest;
use App\Services\Connectors\Http\ConnectorResponse;

interface ConnectorActionInterface
{
    public function key(): string;

    public function provider(): string;

    public function label(): string;

    public function rules(): array;

    public function example(): array;

    public function prepare(
        IntegrationConnection $connection,
        array $parameters,
        mixed $input
    ): ConnectorRequest;

    public function normalize(
        ConnectorResponse $response
    ): array;
}
