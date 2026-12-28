<?php

namespace App\Events;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

final class ExecutionChanged implements ShouldBroadcastNow
{
    public function __construct(
        private readonly string $organizationId,
        private readonly string $executionId,
    ) {}

    public function broadcastOn(): array
    {
        return [
            new PrivateChannel(
                "organizations.{$this->organizationId}.executions.{$this->executionId}"
            ),

            new PrivateChannel(
                "organizations.{$this->organizationId}.monitoring"
            ),
        ];
    }

    public function broadcastAs(): string
    {
        return 'execution.changed';
    }

    public function broadcastWith(): array
    {
        return [
            'changed' => true,
        ];
    }
}
