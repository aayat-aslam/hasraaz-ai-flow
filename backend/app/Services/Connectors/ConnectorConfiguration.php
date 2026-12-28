<?php

namespace App\Services\Connectors;

use App\Models\IntegrationConnection;
use App\Services\Automation\NodeConfiguration;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use JsonException;

class ConnectorConfiguration
{
    public static function parse(array $node): array
    {
        $data = $node['data'] ?? [];

        $actionKey =
            $data['connector_action'] ?? '';

        $connectionId =
            $data['connection_id'] ?? '';

        $raw =
            $data['parameters_json'] ?? '{}';

        if (
            ! is_string($actionKey)
            || ! is_string($connectionId)
            || ! Str::isUuid($connectionId)
            || ! is_string($raw)
            || strlen($raw) > 8192
        ) {
            self::invalid();
        }

        try {

            $decoded = json_decode(

                $raw,

                false,

                32,

                JSON_THROW_ON_ERROR
            );

        } catch (JsonException) {

            self::invalid();
        }

        if (! $decoded instanceof \stdClass) {

            self::invalid();
        }

        $registry = app(
            ConnectorRegistry::class
        );

        $action = $registry->resolve(
            $actionKey
        );

        $parameters = $registry
            ->validateParameters(

                $action,

                (array) $decoded
            );

        return [

            'action' => $action,

            'connection_id' => $connectionId,

            'parameters' => $parameters,
        ];
    }

    public static function resolve(
        array $node,
        string $organizationId
    ): array {
        $configuration = self::parse($node);

        $connection = IntegrationConnection::query()

            ->where(
                'organization_id',
                $organizationId
            )

            ->whereKey(
                $configuration['connection_id']
            )

            ->first();

        if (! $connection) {

            NodeConfiguration::invalidNode(
                $node,
                'The selected connection was not found.'
            );
        }

        if ($connection->status !== 'active') {

            NodeConfiguration::invalidNode(
                $node,
                'The selected connection needs to be connected again.'
            );
        }

        if (
            $connection->provider !==
            $configuration['action']->provider()
        ) {
            NodeConfiguration::invalidNode(
                $node,
                'The selected connection is for a different service.'
            );
        }

        $requiredScopes = config(

            "connectors.providers.{$connection->provider}.scopes",

            []
        );

        if (
            array_diff(
                $requiredScopes,
                $connection->scopes ?? []
            ) !== []
        ) {
            NodeConfiguration::invalidNode(
                $node,
                'The selected connection is missing a required permission.'
            );
        }

        return [

            ...$configuration,

            'connection' => $connection,
        ];
    }

    private static function invalid(): never
    {
        throw ValidationException::withMessages([
            'definition' => [
                'Invalid or unavailable connector configuration.',
            ],
        ]);
    }
}
