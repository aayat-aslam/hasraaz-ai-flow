<?php

namespace App\Services\Monitoring;

use App\Events\ExecutionChanged;

class ExecutionEventPublisher
{
    /**
     * Throws when the WebSocket server doesn't accept the message.
     */
    public function publish(
        string $organizationId,
        string $executionId
    ): void {
        event(new ExecutionChanged($organizationId, $executionId));
    }
}
