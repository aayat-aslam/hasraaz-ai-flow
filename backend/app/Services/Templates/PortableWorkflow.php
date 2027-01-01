<?php

namespace App\Services\Templates;

use App\Services\Workflow\WorkflowGraphValidator;
use Illuminate\Validation\ValidationException;

final class PortableWorkflow
{
    public const FORMAT = 'hasraaz.workflow';

    public const VERSION = 1;

    public const MAX_BYTES = 262144;

    private const NODE_TYPES = [
        'trigger',
        'ai',
        'http',
        'connector',
        'condition',
        'switch',
        'loop',
        'merge',
        'filter',
        'delay',
        'transform',
        'output',
    ];

    private const RECONFIGURE_TYPES = [
        'ai',
        'http',
        'connector',
    ];

    public function __construct(
        private WorkflowGraphValidator $validator
    ) {}

    public function definition(array $graph): array
    {
        $this->assertSize($graph);

        if (
            ! isset($graph['nodes'], $graph['edges'])
            || ! is_array($graph['nodes'])
            || ! is_array($graph['edges'])
        ) {
            $this->fail(
                'Workflow must contain nodes and edges.'
            );
        }

        if (
            count($graph['nodes']) > 100
            || count($graph['edges']) > 200
        ) {
            $this->fail(
                'Portable graph size exceeds limits.'
            );
        }

        $nodes = [];

        foreach ($graph['nodes'] as $node) {
            if (! is_array($node)) {
                $this->fail('Invalid workflow node.');
            }

            $type = $node['type'] ?? '';

            if (! in_array(
                $type,
                self::NODE_TYPES,
                true
            )) {
                $this->fail(
                    'Unsupported portable node type: '.$type
                );
            }

            $this->assertId($node['id'] ?? null);

            $position = $node['position'] ?? [];

            $x = $position['x'] ?? 0;
            $y = $position['y'] ?? 0;

            if (
                ! is_numeric($x)
                || ! is_numeric($y)
                || ! is_finite((float) $x)
                || ! is_finite((float) $y)
                || abs((float) $x) > 100000
                || abs((float) $y) > 100000
            ) {
                $this->fail('Invalid node position.');
            }

            $data = $node['data'] ?? [];

            if (! is_array($data)) {
                $this->fail('Invalid node configuration.');
            }

            if ($type === 'trigger') {
                // A portable workflow always starts manually.
                $data = [
                    'label' => 'Manual trigger',
                ];
            } elseif (
                in_array(
                    $type,
                    self::RECONFIGURE_TYPES,
                    true
                )
            ) {
                $data = [
                    'label' => ucfirst($type),
                    'needs_configuration' => true,
                ];
            } else {
                // Or an unfinished node could be published after the import.
                $unconfigured = ($data['needs_configuration'] ?? false) === true;

                $data = $this->removeSensitiveFields(
                    $data
                );

                unset(
                    $data['_subflow_source'],
                    $data['_subflow_origin'],
                    $data['needs_configuration'],
                    $data['configuration_hint']
                );

                if ($unconfigured) {
                    $data['needs_configuration'] = true;
                }
            }

            $nodes[] = [
                'id' => $node['id'],
                'type' => $type,

                'position' => [
                    'x' => (float) $x,
                    'y' => (float) $y,
                ],

                'data' => $data,
            ];
        }

        $edges = [];

        foreach ($graph['edges'] as $edge) {
            if (! is_array($edge)) {
                $this->fail('Invalid edge.');
            }

            foreach (['id', 'source', 'target'] as $key) {
                $this->assertId($edge[$key] ?? null);
            }

            $clean = [
                'id' => $edge['id'],
                'source' => $edge['source'],
                'target' => $edge['target'],
            ];

            foreach (
                ['sourceHandle', 'targetHandle'] as $handle
            ) {
                if (
                    isset($edge[$handle])
                    && $edge[$handle] !== ''
                ) {
                    $this->assertId($edge[$handle]);

                    $clean[$handle] = $edge[$handle];
                }
            }

            $edges[] = $clean;
        }

        $result = [
            'nodes' => $nodes,
            'edges' => $edges,

            // Every definition needs them, but they belong to the original.
            'settings' => [],
        ];

        // Structural validation only. Credentials are not
        // required until the imported draft is published.
        $this->validator->validateStructure($result);

        $this->assertSize($result);

        return $result;
    }

    public function package(array $graph): array
    {
        $definition = $this->definition($graph);

        return [
            'format' => self::FORMAT,

            'format_version' => self::VERSION,

            'checksum' => CanonicalJson::hash(
                $definition
            ),

            'definition' => $definition,
        ];
    }

    public function unpack(array $package): array
    {
        $this->assertSize($package);

        if (
            ($package['format'] ?? null) !== self::FORMAT
            || ($package['format_version'] ?? null)
            !== self::VERSION
            || ! is_array($package['definition'] ?? null)
        ) {
            $this->fail(
                'Unsupported workflow package format.'
            );
        }

        $checksum = $package['checksum'] ?? null;

        if (
            ! is_string($checksum)
            || ! preg_match('/^[a-f0-9]{64}$/', $checksum)
            || ! hash_equals(
                CanonicalJson::hash($package['definition']),
                $checksum
            )
        ) {
            $this->fail(
                'Workflow package checksum mismatch.'
            );
        }

        return $this->definition(
            $package['definition']
        );
    }

    private function removeSensitiveFields(
        array $data,
        int $depth = 0
    ): array {
        if ($depth > 20) {
            $this->fail(
                'Workflow configuration is too deeply nested.'
            );
        }

        foreach ($data as $key => $value) {
            $normalized = strtolower(
                preg_replace(
                    '/[^a-zA-Z0-9]/',
                    '',
                    (string) $key
                )
            );

            if (preg_match(
                '/secret|password|credential|authorization|apikey|accesstoken|refreshtoken|cookie|privatekey|connectionid|webhookurl/',
                $normalized
            )) {
                unset($data[$key]);

                continue;
            }

            if (is_array($value)) {
                $data[$key] = $this->removeSensitiveFields(
                    $value,
                    $depth + 1
                );
            }
        }

        return $data;
    }

    private function assertSize(array $value): void
    {
        if (
            strlen(CanonicalJson::encode($value))
            > self::MAX_BYTES
        ) {
            $this->fail(
                'Workflow package exceeds 256 KiB.'
            );
        }
    }

    private function assertId(mixed $id): void
    {
        if (
            ! is_string($id)
            || ! preg_match(
                '/^[a-zA-Z0-9_-]{1,100}$/',
                $id
            )
        ) {
            $this->fail(
                'Invalid node, edge or handle identifier.'
            );
        }
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages([
            'definition' => [$message],
        ]);
    }
}
