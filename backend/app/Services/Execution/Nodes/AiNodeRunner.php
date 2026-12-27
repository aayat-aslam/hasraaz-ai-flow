<?php

namespace App\Services\Execution\Nodes;

use App\Contracts\Execution\ContextualNodeRunnerInterface;
use App\Services\Execution\ExecutionContext;
use App\Services\Execution\NodeResult;
use App\Services\AI\AiGateway;

class AiNodeRunner implements ContextualNodeRunnerInterface
{
    public function __construct(
        private readonly AiGateway $gateway
    ) {}

    public function executeWithContext(
        array $node,

        mixed $input,

        ExecutionContext $context
    ): NodeResult {
        return new NodeResult(
            value: $this->gateway->generate(
                $node,
                $input,
                $context
            )
        );
    }

    /**
     * The gateway records every request. Running the node again returns the
     * saved result, or fails if the first request's outcome is unknown.
     */
    public function safeToRepeat(): bool
    {
        return true;
    }
}
