<?php

namespace Tests\Unit\Monitoring;

use App\Events\ExecutionChanged;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Support\Str;
use Tests\TestCase;

class ExecutionChangedTest extends TestCase
{
    public function test_execution_events_use_private_channels(): void
    {
        $organizationId = (string) Str::uuid();

        $executionId = (string) Str::uuid();

        $event = new ExecutionChanged(
            $organizationId,
            $executionId
        );

        $channels = $event->broadcastOn();

        $this->assertCount(2, $channels);

        foreach ($channels as $channel) {
            $this->assertInstanceOf(
                PrivateChannel::class,
                $channel
            );
        }

        $this->assertSame(
            "private-organizations.{$organizationId}.executions.{$executionId}",
            $channels[0]->name
        );

        $this->assertSame(
            "private-organizations.{$organizationId}.monitoring",
            $channels[1]->name
        );
    }

    public function test_broadcast_exposes_no_sensitive_payload(): void
    {
        $event = new ExecutionChanged(
            (string) Str::uuid(),
            (string) Str::uuid()
        );

        $this->assertSame(
            ['changed' => true],
            $event->broadcastWith()
        );

        $this->assertSame(
            'execution.changed',
            $event->broadcastAs()
        );
    }
}
