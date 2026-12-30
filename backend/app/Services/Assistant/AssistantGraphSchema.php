<?php

namespace App\Services\Assistant;

final class AssistantGraphSchema
{
    public function __construct(
        private AssistantNodeCatalog $catalog
    ) {}

    private function object(array $properties): array
    {
        return [
            'type' => 'object',

            'properties' => $properties,

            'required' => array_keys($properties),

            'additionalProperties' => false,
        ];
    }

    public function schema(): array
    {
        $string = ['type' => 'string'];

        return $this->object([
            'title' => $string,

            'summary' => $string,

            'nodes' => [
                'type' => 'array',

                'items' => $this->object([
                    'key' => $string,

                    'type' => [
                        'type' => 'string',

                        'enum' => $this->catalog->types(),
                    ],

                    'label' => $string,

                    'configuration_hint' => $string,
                ]),
            ],

            'edges' => [
                'type' => 'array',

                'items' => $this->object([
                    'source' => $string,

                    'target' => $string,

                    'branch' => [
                        'type' => 'string',

                        'enum' => [
                            'default',
                            'true',
                            'false',
                        ],
                    ],
                ]),
            ],

            'recommendations' => [
                'type' => 'array',

                'items' => $this->object([
                    'category' => [
                        'type' => 'string',

                        'enum' => [
                            'performance',
                            'cost',
                            'reliability',
                            'security',
                            'configuration',
                        ],
                    ],

                    'node_key' => $string,

                    'message' => $string,
                ]),
            ],
        ]);
    }
}
