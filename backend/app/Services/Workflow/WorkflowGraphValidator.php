<?php

namespace App\Services\Workflow;

use App\Services\AI\AiNodeConfiguration;
use App\Services\Automation\GraphExtensions;
use App\Services\Automation\Predicate;
use App\Services\Automation\Triggers\CronSchedule;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class WorkflowGraphValidator
{
    private const NODE_TYPES = GraphExtensions::NODE_TYPES;

    public function validateStructure(array $definition): void
    {
        Validator::make($definition, [
            'nodes' => ['present', 'array', 'list', 'max:200'],
            'nodes.*.id' => ['required', 'string', 'max:100', 'distinct:strict'],
            'nodes.*.type' => ['required', 'in:'.implode(',', self::NODE_TYPES)],
            'nodes.*.position.x' => ['required', 'numeric'],
            'nodes.*.position.y' => ['required', 'numeric'],
            'nodes.*.data' => ['present', 'array'],
            'edges' => ['present', 'array', 'list', 'max:500'],
            'edges.*.id' => ['required', 'string', 'max:100', 'distinct:strict'],
            'edges.*.source' => ['required', 'string'],
            'edges.*.target' => ['required', 'string'],
            'edges.*.sourceHandle' => ['nullable', 'string', 'max:100'],
            'edges.*.targetHandle' => ['nullable', 'string', 'max:100'],
            'settings' => ['present', 'array'],
        ])->validate();

        foreach ($definition['nodes'] as $node) {
            if ($node['type'] !== 'ai') {
                continue;
            }

            Validator::make([
                'data' => $node['data'],
            ], [
                'data' => [
                    'present',
                    'array:label,provider,model,prompt,credential_id,response_format,max_output_tokens,schema_fields,voice_id,input_mapping,output_mapping,needs_configuration,configuration_hint,_subflow_origin',
                ],
                'data.label' => 'nullable|string|max:120',
                'data.provider' => 'nullable|string|max:30',
                'data.model' => 'nullable|string|max:150',
                'data.prompt' => 'nullable|string|max:16000',
                'data.credential_id' => 'nullable|uuid',
                'data.response_format' => 'nullable|in:text,json',
                'data.max_output_tokens' => 'nullable|integer|min:1|max:'
                    .config('ai.max_output_tokens'),
                'data.schema_fields' => 'nullable|string|max:4000',
                'data.voice_id' => 'nullable|string|max:64',
                'data.input_mapping' => 'nullable|string|max:4096',
                'data.output_mapping' => 'nullable|string|max:4096',
                // Set by an import, the AI assistant and SubworkflowCompiler.
                'data.needs_configuration' => 'nullable|boolean',
                'data.configuration_hint' => 'nullable|string|max:1000',
                'data._subflow_origin' => 'nullable|array',
            ])->validate();
        }

        if (strlen(json_encode($definition)) > 524288) {
            $this->fail('definition', 'Workflow is too large.');
        }

        $nodes = collect($definition['nodes'])
            ->keyBy('id');

        $connections = [];

        foreach ($definition['edges'] as $edge) {
            $source = $nodes->get($edge['source']);
            $target = $nodes->get($edge['target']);

            if (! $source || ! $target) {
                $this->fail('edges', 'Connection contains an unknown node.');
            }

            if ($edge['source'] === $edge['target']) {
                $this->fail('edges', 'A node cannot connect to itself.');
            }

            if ($source['type'] === 'output' || $target['type'] === 'trigger') {
                $this->fail('edges', 'Invalid trigger or output connection.');
            }

            if (! GraphExtensions::validSourceHandle(
                $source['type'],
                $edge['sourceHandle'] ?? null
            )) {
                $this->failNode(
                    $source,
                    'definition',
                    'Invalid source handle.'
                );
            }

            if (! in_array($edge['targetHandle'] ?? null, [null, 'in'], true)) {
                $this->fail('edges', 'Invalid input port.');
            }

            $connection = json_encode([
                $edge['source'],
                $edge['target'],
                $edge['sourceHandle'] ?? 'out',
                $edge['targetHandle'] ?? 'in',
            ]);

            if (isset($connections[$connection])) {
                $this->fail('edges', 'Duplicate connections are not allowed.');
            }

            $connections[$connection] = true;
        }

        $this->validateNoCycles($definition);
    }

    private function validateNoCycles(array $definition): void
    {
        $degrees = [];
        $adjacency = [];

        foreach ($definition['nodes'] as $node) {
            $degrees[$node['id']] = 0;
            $adjacency[$node['id']] = [];
        }

        foreach ($definition['edges'] as $edge) {
            $degrees[$edge['target']]++;

            $adjacency[$edge['source']][] = $edge['target'];
        }

        $queue = array_keys(array_filter($degrees, fn ($degree) => $degree === 0));

        $visited = 0;

        while (! empty($queue)) {
            $current = array_shift($queue);

            $visited++;

            foreach ($adjacency[$current] as $target) {
                $degrees[$target]--;

                if ($degrees[$target] === 0) {
                    $queue[] = $target;
                }
            }
        }

        if ($visited !== count($degrees)) {
            $this->fail('edges', 'Circular connections are not allowed.');
        }
    }

    public function validateForPublishing(array $definition): void
    {
        $this->validateStructure($definition);

        $nodes = collect($definition['nodes']);

        $triggers = $nodes->where('type', 'trigger')->values();

        if ($triggers->count() !== 1) {
            $this->fail('nodes', 'Exactly one trigger is required.');
        }

        if (! $nodes->contains('type', 'output')) {
            $this->fail('nodes', 'At least one output is required.');
        }

        $edges = collect($definition['edges']);

        $visited = [];
        $queue = [$triggers[0]['id']];

        while (! empty($queue)) {
            $current = array_shift($queue);

            if (isset($visited[$current])) {
                continue;
            }

            $visited[$current] = true;

            foreach ($edges->where('source', $current) as $edge) {
                $queue[] = $edge['target'];
            }
        }

        if (count($visited) !== $nodes->count()) {
            $unreachable = $nodes->first(
                fn ($node) => ! isset($visited[$node['id']])
            );

            $this->failNode(
                $unreachable,
                'nodes',
                'This node must be reachable from the trigger.'
            );
        }

        foreach ($nodes as $node) {
            $outgoing = $edges->where('source', $node['id']);

            if ($node['type'] !== 'output' && $outgoing->isEmpty()) {
                $this->failNode(
                    $node,
                    'nodes',
                    'This node needs an outgoing connection.'
                );
            }

            $rules = match ($node['type']) {
                'ai' => [
                    'provider' => 'required|in:'.implode(',', config('ai.providers')),
                    'model' => 'required|string|max:150',
                    'prompt' => in_array(
                        $node['data']['provider'] ?? null,
                        config('ai.speech_providers'),
                        true
                    ) ? 'nullable|string|max:16000' : 'required|string|max:16000',
                ],

                'trigger' => [
                    'mode' => 'sometimes|in:manual,webhook,schedule',
                    'cron' => 'required_if:mode,schedule|nullable|string|max:120',
                ],

                // GraphExtensions checks the rules of rules_json.
                'condition' => ($node['data']['rules_json'] ?? '') !== '' ? [] : [
                    'field' => 'required|string|max:200',
                    'operator' => 'required|in:'.implode(',', Predicate::OPERATORS),
                    'value' => 'nullable|string|max:2000',
                ],

                'http' => [
                    'method' => 'required|in:GET,POST,PUT,PATCH,DELETE',
                    'url' => 'required|url:https|max:2048',
                ],

                'transform' => [
                    'expression' => 'required|string|max:8000',
                ],

                default => [],
            };

            $validator = Validator::make($node['data'], $rules);

            if ($validator->fails()) {
                $field = $validator->errors()->keys()[0];

                $this->failNode(
                    $node,
                    $field,
                    $validator->errors()->first($field)
                );
            }

            if (
                $node['type'] === 'trigger'
                && ($node['data']['mode'] ?? 'manual') === 'schedule'
            ) {
                try {
                    // The same check as when the schedule is enabled.
                    (new CronSchedule)->next($node['data']['cron'], now());
                } catch (ValidationException $exception) {
                    $this->failNode(
                        $node,
                        'cron',
                        $exception->validator->errors()->first()
                    );
                }
            }

            if ($node['type'] === 'condition') {
                $handles = $outgoing
                    ->pluck('sourceHandle');

                if (
                    ! $handles->contains('true') ||
                    ! $handles->contains('false')
                ) {
                    $this->failNode(
                        $node,
                        'edges',
                        'Both condition branches must be connected.'
                    );
                }
            }

            if ($node['type'] === 'ai') {
                try {
                    AiNodeConfiguration::parse($node['data']);
                } catch (ValidationException $exception) {
                    $errors = $exception->validator->errors();

                    $this->failNode(
                        $node,
                        $errors->keys()[0],
                        $errors->first()
                    );
                }
            }
        }
        GraphExtensions::validatePublishing($definition);
    }

    /**
     * Name the node in the message, so the user knows which one to fix.
     */
    private function failNode(
        array $node,
        string $field,
        string $message
    ): never {
        $name = NodeName::for($node);

        $this->fail($field, "\"{$name}\": {$message}");
    }

    private function fail(
        string $field,
        string $message
    ): never {
        throw ValidationException::withMessages([
            $field => [$message],
        ]);
    }
}
