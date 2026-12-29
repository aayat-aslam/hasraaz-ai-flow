<?php

namespace App\Services\Automation;

use App\Models\NodeExecution;
use App\Services\Execution\FieldPath;
use App\Services\Workflow\NodeName;

/**
 * What a condition checked in a run, which of its rules matched, and
 * which nodes run or are skipped because of it.
 */
class ConditionOutcome
{
    public static function for(NodeExecution $node): ?array
    {
        if ($node->node_type !== 'condition' || $node->branch === null) {
            return null;
        }

        $definition = $node->execution->publishedVersion->definition;

        $data = collect($definition['nodes'])
            ->firstWhere('id', $node->node_key)['data'];

        // The rules are checked after the mapping, as in the run.
        $input = Mapping::apply(
            $node->input_data['value'] ?? null,
            $data['input_mapping'] ?? null
        );

        return [
            'met' => $node->branch === 'true',

            'mode' => $data['rules_mode'] ?? 'all',

            'rules' => array_map(
                static fn (array $rule) => [
                    'field' => $rule['field'],
                    'operator' => $rule['operator'],
                    'value' => $rule['value'] ?? null,
                    'found' => FieldPath::resolve($input, $rule['field'])[0],
                    'met' => Predicate::matches($input, $rule),
                ],
                Predicate::rules($data)
            ),
        ] + self::following($node, $definition);
    }

    /**
     * A node on the branch not taken can still run through another path,
     * so what happened to it counts.
     */
    private static function following(
        NodeExecution $node,
        array $definition
    ): array {
        $specifications = array_column($definition['nodes'], null, 'id');

        $statuses = $node->execution->nodes()->pluck('status', 'node_key');

        $names = static fn (bool $taken, callable $include) => collect($definition['edges'])
            ->filter(static fn (array $edge) => $edge['source'] === $node->node_key
                && (($edge['sourceHandle'] ?? null) === $node->branch) === $taken
                && $include($statuses[$edge['target']] ?? null))
            ->map(static fn (array $edge) => NodeName::for(
                $specifications[$edge['target']]
            ))
            ->values()
            ->all();

        return [
            'next' => $names(true, static fn (?string $status) => ! in_array(
                $status,
                ['skipped', 'cancelled'],
                true
            )),

            'skipped' => $names(
                false,
                static fn (?string $status) => $status === 'skipped'
            ),
        ];
    }
}
