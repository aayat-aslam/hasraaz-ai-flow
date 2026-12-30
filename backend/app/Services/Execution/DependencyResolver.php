<?php

namespace App\Services\Execution;

use App\Models\WorkflowExecution;
use Illuminate\Support\Collection;

class DependencyResolver
{
    public function incomingEdges(
        array $definition,
        string $nodeKey
    ): array {
        return array_values(
            array_filter(
                $definition['edges'],
                fn ($edge) => $edge['target'] === $nodeKey
            )
        );
    }

    public function dependenciesSettled(
        array $edges,
        Collection $nodes
    ): bool {
        foreach ($edges as $edge) {
            $parent = $nodes->get(
                $edge['source']
            );

            if (
                ! $parent ||
                ! in_array(
                    $parent->status,
                    ['succeeded', 'skipped'],
                    true
                )
            ) {
                return false;
            }
        }

        return true;
    }

    public function activeParentOutputs(
        array $edges,
        Collection $nodes
    ): array {
        $outputs = [];

        foreach ($edges as $edge) {
            $parent = $nodes->get(
                $edge['source']
            );

            if (! $parent || $parent->status !== 'succeeded') {
                continue;
            }

            if (
                in_array(
                    $parent->node_type,
                    ['condition', 'switch'],
                    true
                ) &&
                $parent->branch !==
                ($edge['sourceHandle'] ?? null)
            ) {
                continue;
            }

            // Nodes of a sub-workflow get new IDs when it is compiled. Their
            // field paths still use the original ones.
            $outputs[DependencyInputKey::resolve($edge)] =
                $parent->output_data['value'] ?? null;
        }

        return $outputs;
    }

    public function resolveInput(
        WorkflowExecution $execution,
        array $definition,
        string $nodeKey,
        Collection $nodes,
        bool $forceMap = false
    ): mixed {
        $incoming = $this->incomingEdges(
            $definition,
            $nodeKey
        );

        if (! $incoming) {
            return $execution->input_data;
        }

        $outputs = $this->activeParentOutputs(
            $incoming,
            $nodes
        );

        if ($forceMap) {
            return $outputs;
        }

        if (count($outputs) === 1) {
            return array_values($outputs)[0];
        }

        return $outputs;
    }
}
