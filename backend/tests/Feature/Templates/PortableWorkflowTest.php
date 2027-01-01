<?php

namespace Tests\Feature\Templates;

use App\Services\Templates\CanonicalJson;
use App\Services\Templates\PortableWorkflow;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

final class PortableWorkflowTest extends TestCase
{
    private function graph(
        string $middleType = 'ai',
        array $data = []
    ): array {
        return [
            'nodes' => [
                [
                    'id' => 'trigger',

                    'type' => 'trigger',

                    'position' => [
                        'x' => 0,
                        'y' => 0,
                    ],

                    'data' => [
                        'label' => 'Trigger',
                        'mode' => 'webhook',
                        'secret' => 'example-secret',
                    ],
                ],

                [
                    'id' => 'middle',

                    'type' => $middleType,

                    'position' => [
                        'x' => 200,
                        'y' => 0,
                    ],

                    'data' => [
                        'label' => 'Middle',
                        ...$data,
                    ],
                ],

                [
                    'id' => 'output',

                    'type' => 'output',

                    'position' => [
                        'x' => 400,
                        'y' => 0,
                    ],

                    'data' => [
                        'label' => 'Output',
                    ],
                ],
            ],

            'edges' => [
                [
                    'id' => 'edge-a',

                    'source' => 'trigger',

                    'target' => 'middle',
                ],

                [
                    'id' => 'edge-b',

                    'source' => 'middle',

                    'target' => 'output',
                ],
            ],
        ];
    }

    #[TestWith(['condition'])]
    #[TestWith(['transform'])]
    #[TestWith(['filter'])]
    #[TestWith(['merge'])]
    #[TestWith(['delay'])]
    public function test_an_unfinished_node_stays_marked(string $type): void
    {
        $graph = fn (array $data) => $this->graph($type, [...$data, 'configuration_hint' => 'Private tip']);

        if ($type === 'condition') {
            $graph = function (array $data) use ($graph): array {
                $result = $graph($data);
                $result['edges'][1]['sourceHandle'] = 'true';
                $result['edges'][] = [...$result['edges'][1], 'id' => 'edge-c', 'sourceHandle' => 'false', 'target' => 'other'];
                $result['nodes'][] = [...$result['nodes'][2], 'id' => 'other'];

                return $result;
            };
        }

        $portable = app(PortableWorkflow::class);
        $data = fn (array $data) => $portable->unpack($portable->package($graph($data)))['nodes'][1]['data'];

        $this->assertSame(['label' => 'Middle', 'needs_configuration' => true], $data(['needs_configuration' => true]));
        $this->assertSame(['label' => 'Middle'], $data(['needs_configuration' => false]));
        $this->assertSame(['label' => 'Middle'], $data([]));
    }

    public function test_ai_credentials_are_removed(): void
    {
        $graph = $this->graph('ai', [
            'credential_id' => 'private-credential',

            'prompt' => 'Private instructions',

            'api_key' => 'secret-key',
        ]);

        $result = app(PortableWorkflow::class)
            ->definition($graph);

        $data = $result['nodes'][1]['data'];

        $this->assertArrayNotHasKey(
            'credential_id',
            $data
        );

        $this->assertArrayNotHasKey(
            'prompt',
            $data
        );

        $this->assertTrue(
            $data['needs_configuration']
        );
    }

    public function test_http_credentials_are_removed(): void
    {
        $graph = $this->graph('http', [
            'url' => 'https://private.example',

            'headers' => [
                'Authorization' => 'Bearer secret',
            ],
        ]);

        $result = app(PortableWorkflow::class)
            ->definition($graph);

        $this->assertArrayNotHasKey(
            'headers',

            $result['nodes'][1]['data']
        );

        $this->assertArrayNotHasKey(
            'url',

            $result['nodes'][1]['data']
        );
    }

    public function test_connector_connections_are_removed(): void
    {
        $graph = $this->graph('connector', [
            'connection_id' => 'private-connection',
        ]);

        $result = app(PortableWorkflow::class)
            ->definition($graph);

        $this->assertArrayNotHasKey(
            'connection_id',

            $result['nodes'][1]['data']
        );
    }

    public function test_trigger_is_normalized(): void
    {
        $result = app(PortableWorkflow::class)
            ->definition($this->graph());

        $data = $result['nodes'][0]['data'];

        $this->assertSame(
            'Manual trigger',

            $data['label']
        );

        $this->assertArrayNotHasKey(
            'secret',

            $data
        );

        $this->assertArrayNotHasKey(
            'mode',

            $data
        );
    }

    public function test_invalid_checksum_is_rejected(): void
    {
        $package = app(PortableWorkflow::class)
            ->package($this->graph());

        $package['checksum'] = str_repeat('0', 64);

        $this->expectException(
            ValidationException::class
        );

        app(PortableWorkflow::class)
            ->unpack($package);
    }

    public function test_unsupported_format_is_rejected(): void
    {
        $this->expectException(
            ValidationException::class
        );

        app(PortableWorkflow::class)->unpack([
            'format' => 'unknown',

            'format_version' => 1,

            'definition' => [],
        ]);
    }

    public function test_subworkflow_reference_is_not_portable(): void
    {
        $this->expectException(
            ValidationException::class
        );

        app(PortableWorkflow::class)
            ->definition(
                $this->graph('subworkflow')
            );
    }

    public function test_valid_package_can_be_unpacked(): void
    {
        $service = app(PortableWorkflow::class);

        $package = $service->package(
            $this->graph()
        );

        $this->assertSame(
            $package['checksum'],

            CanonicalJson::hash(
                $package['definition']
            )
        );

        $this->assertEquals(
            $package['definition'],

            $service->unpack($package)
        );
    }
}
