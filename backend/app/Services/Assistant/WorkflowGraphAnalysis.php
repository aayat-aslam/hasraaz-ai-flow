<?php

namespace App\Services\Assistant;

final class WorkflowGraphAnalysis
{
    public function analyze(array $graph): array
    {
        $keys = [];

        $nodes = [];

        $edges = [];

        $counts = [];

        foreach ($graph['nodes'] ?? [] as $index => $node) {
            $key = 'n'.($index + 1);

            $keys[$node['id']] = $key;

            $type = $node['type'];

            $counts[$type] =
                ($counts[$type] ?? 0) + 1;

            $nodes[] = [
                'key' => $key,

                'type' => $type,
            ];
        }

        foreach ($graph['edges'] ?? [] as $edge) {
            if (
                ! isset(
                    $keys[$edge['source']],
                    $keys[$edge['target']]
                )
            ) {
                continue;
            }

            $handle =
                $edge['sourceHandle'] ?? null;

            $edges[] = [
                'source' => $keys[$edge['source']],

                'target' => $keys[$edge['target']],

                'branch' => in_array(
                    $handle,
                    ['true', 'false'],
                    true
                )
                        ? $handle
                        : ($handle ? 'branch' : 'default'),
            ];
        }

        $recommendations = [];

        if (($counts['ai'] ?? 0) > 1) {
            $recommendations[] = [
                'category' => 'cost',

                'message' => 'Review whether multiple AI calls can safely be combined.',
            ];
        }

        if (
            ($counts['http'] ?? 0)
            + ($counts['connector'] ?? 0)
            > 0
        ) {
            $recommendations[] = [
                'category' => 'reliability',

                'message' => 'Review external operations for idempotency and failure handling.',
            ];
        }

        if (count($nodes) > 15) {
            $recommendations[] = [
                'category' => 'performance',

                'message' => 'Consider reusable sub-workflows for stable sections of the graph.',
            ];
        }

        return [
            'nodes' => $nodes,

            'edges' => $edges,

            'statistics' => [
                'node_count' => count($nodes),

                'edge_count' => count($edges),

                'node_types' => $counts,
            ],

            'recommendations' => $recommendations,
        ];
    }
}
