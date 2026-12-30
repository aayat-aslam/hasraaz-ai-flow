<?php

namespace App\Services\Automation;

class GraphExtensions
{
    public const NODE_TYPES = [
        'trigger',
        'ai',
        'condition',
        'http',
        'transform',
        'output',
        'switch',
        'loop',
        'merge',
        'filter',
        'delay',
        'connector',
        // Written by the user, and replaced by its nodes when publishing.
        'subworkflow',
        // Only in published versions: SubworkflowCompiler.
        'subflow_boundary',
    ];

    public static function validSourceHandle(
        string $nodeType,
        mixed $handle
    ): bool {
        if ($nodeType === 'output') {
            return false;
        }

        if ($nodeType === 'condition') {

            return in_array(
                $handle,
                ['true', 'false'],
                true
            );
        }

        if ($nodeType === 'switch') {

            return $handle === 'default'
                || (
                    is_string($handle)
                    && preg_match(
                        '/^case-[a-zA-Z0-9_-]{1,32}$/D',
                        $handle
                    ) === 1
                );
        }

        return $handle === null || $handle === 'out';
    }

    public static function validatePublishing(
        array $definition
    ): void {
        foreach ($definition['nodes'] as $node) {

            NodeConfiguration::validate($node);

            if ($node['type'] !== 'switch') {
                continue;
            }

            $requiredHandles = ['default'];

            foreach (
                NodeConfiguration::cases(
                    $node['data'] ?? []
                ) as $case
            ) {
                $requiredHandles[] =
                    'case-'.$case['id'];
            }

            $usedHandles = [];

            foreach ($definition['edges'] as $edge) {

                if ($edge['source'] !== $node['id']) {
                    continue;
                }

                $handle = $edge['sourceHandle'] ?? null;

                if (! in_array(
                    $handle,
                    $requiredHandles,
                    true
                )) {
                    NodeConfiguration::invalidNode(
                        $node,
                        'Switch contains an invalid outgoing handle.'
                    );
                }

                $usedHandles[] = $handle;
            }

            foreach ($requiredHandles as $handle) {

                if (! in_array(
                    $handle,
                    $usedHandles,
                    true
                )) {
                    NodeConfiguration::invalidNode(
                        $node,
                        'All switch branches must be connected.'
                    );
                }
            }
        }
    }
}
