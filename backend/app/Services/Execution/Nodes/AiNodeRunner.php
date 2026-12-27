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
}
