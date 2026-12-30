<?php

namespace App\Services\Assistant;

final class AssistantNodeCatalog
{
    public function all(): array
    {
        return [
            'trigger' => [
                'description' => 'Manual workflow starting point.',

                'requires_configuration' => false,
            ],

            'ai' => [
                'description' => 'Generate, classify, extract or summarize information.',

                'requires_configuration' => true,
            ],

            'http' => [
                'description' => 'Perform an approved external HTTP request.',

                'requires_configuration' => true,
            ],

            'connector' => [
                'description' => 'Call a configured third-party integration action.',

                'requires_configuration' => true,
            ],

            'condition' => [
                'description' => 'Route data through true and false branches.',

                'requires_configuration' => true,
            ],

            'transform' => [
                'description' => 'Transform or restructure input data.',

                'requires_configuration' => true,
            ],

            'filter' => [
                'description' => 'Filter a collection according to conditions.',

                'requires_configuration' => true,
            ],

            'merge' => [
                'description' => 'Combine results from upstream dependencies.',

                'requires_configuration' => true,
            ],

            'delay' => [
                'description' => 'Delay downstream execution for a bounded period.',

                'requires_configuration' => true,
            ],

            'output' => [
                'description' => 'Return the final workflow result.',

                'requires_configuration' => false,
            ],
        ];
    }

    public function types(): array
    {
        return array_keys(
            $this->all()
        );
    }

    public function requiresConfiguration(
        string $type
    ): bool {
        return $this->all()[$type]['requires_configuration'] ?? true;
    }
}
