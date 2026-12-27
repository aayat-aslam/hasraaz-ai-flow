<?php

namespace App\Services\Execution;

use App\Contracts\Execution\NodeRunnerInterface;
use App\Services\Execution\Nodes\ManualTriggerRunner;
use App\Services\Execution\Nodes\ConditionRunner;
use App\Services\Execution\Nodes\TransformRunner;
use App\Services\Execution\Nodes\OutputRunner;
use App\Services\Workflow\NodeName;
use Illuminate\Validation\ValidationException;
use App\Contracts\Execution\ContextualNodeRunnerInterface;
use App\Services\AI\AiNodeConfiguration;

class NodeRegistry
{
    private array $runners = [];

    public function __construct()
    {
        $this->register(
            'trigger',
            new ManualTriggerRunner()
        );

        $this->register(
            'condition',
            new ConditionRunner()
        );

        $this->register(
            'transform',
            new TransformRunner()
        );

        $this->register(
            'output',
            new OutputRunner()
        );
    }

    public function register(
        string $type,
        NodeRunnerInterface|ContextualNodeRunnerInterface $runner
    ): void {
        $this->runners[$type] = $runner;
    }

    public function supports(string $type): bool
    {
        return isset($this->runners[$type]);
    }

    /**
     * Unknown types count as unsafe, so they are never repeated.
     */
    public function safeToRepeat(string $type): bool
    {
        return $this->supports($type) &&
            $this->runners[$type]->safeToRepeat();
    }

    public function resolve(
        string $type
    ): NodeRunnerInterface|ContextualNodeRunnerInterface {
        if (!$this->supports($type)) {
            throw new \LogicException(
                "Unsupported node type: {$type}"
            );
        }

        return $this->runners[$type];
    }

    public function validateExecutable(
        array $definition,
        string $organizationId
    ): void {
        foreach ($definition['nodes'] as $node) {
            $type = $node['type'];

            if (!$this->supports($type)) {
                $name = match ($type) {
                    'ai' => 'AI',
                    'http' => 'HTTP',
                    default => ucfirst($type),
                };

                $this->fail($node, "{$name} nodes can't run yet.");
            }

            $mode = $node['data']['mode'] ?? 'manual';

            if ($type === 'trigger' && $mode !== 'manual') {
                $this->fail(
                    $node,
                    ucfirst($mode) . " triggers can't run yet. Use a manual trigger."
                );
            }

            $path = match ($type) {
                'condition' => $node['data']['field'] ?? '',
                'transform' => $node['data']['expression'] ?? '',
                'output' => ($node['data']['field'] ?? null) ?: '$',
                default => '$',
            };

            if (!is_string($path) || !FieldPath::valid($path)) {
                $this->fail(
                    $node,
                    'Enter a field path such as customer.name, or $ for the whole input.'
                );
            }

            if ($type === 'ai') {
                try {
                    AiNodeConfiguration::resolveResources(
                        $node['data'],
                        $organizationId
                    );
                } catch (ValidationException $exception) {
                    $this->fail(
                        $node,
                        $exception->validator->errors()->first(),
                        $exception->validator->errors()->keys()[0]
                    );
                }
            }
        }
    }

    private function fail(
        array $node,
        string $message,
        string $field = 'nodes'
    ): never {
        $name = NodeName::for($node);

        throw ValidationException::withMessages([
            $field => ["\"{$name}\": {$message}"],
        ]);
    }
}
