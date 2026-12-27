<?php

namespace App\Contracts\Execution;

use App\Services\Execution\NodeResult;

interface NodeRunnerInterface
{
    /**
     * $idempotencyKey is the same on every attempt of this node in this
     * run. Send it to external services so they can ignore duplicates.
     *
     * Throw RetryableNodeException only when the action certainly did
     * not happen, and NodeFailedException for any other known failure.
     */
    public function execute(
        array $node,
        mixed $input,
        string $idempotencyKey
    ): NodeResult;

    /**
     * Whether the node may run again when a worker died and nobody knows
     * if it finished. Return false if it changes anything outside this
     * application, such as sending a request or an email.
     */
    public function safeToRepeat(): bool;
}
