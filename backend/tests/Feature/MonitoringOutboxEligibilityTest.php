<?php

namespace Tests\Feature;

use App\Services\Execution\ExecutionEngine;
use App\Services\Monitoring\ExecutionEventPublisher;
use App\Services\Monitoring\ExecutionEventRelay;
use App\Services\Monitoring\OperationalIncidents;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Mockery;

class MonitoringOutboxEligibilityTest extends AutomationTestCase
{
    public function test_future_delivery_is_not_published(): void
    {
        [$user, $organization, $workflow] = $this->publishedWorkflow();

        $execution = app(ExecutionEngine::class)->start(
            $workflow,
            $user,
            [],
            (string) Str::uuid()
        )['execution'];

        // All of them, because one message covers every event that is due.
        $waiting = DB::table('execution_event_deliveries')->update([
            'status' => 'pending',
            'available_at' => now()->addMinute(),
        ]);

        $this->assertGreaterThan(0, $waiting);

        $publisher = Mockery::mock(
            ExecutionEventPublisher::class
        );

        $publisher->shouldNotReceive('publish');

        $this->relay($publisher)->deliver($execution->id);

        $this->assertSame(
            $waiting,
            DB::table('execution_event_deliveries')
                ->where('status', 'pending')
                ->where('attempts', 0)
                ->count()
        );

        // The same call does send them once they are due.
        $this->travel(2)->minutes();

        $publisher = Mockery::mock(
            ExecutionEventPublisher::class
        );

        $publisher->shouldReceive('publish')
            ->once()
            ->with($organization->id, $execution->id);

        $this->relay($publisher)->deliver($execution->id);

        $this->assertSame(
            $waiting,
            DB::table('execution_event_deliveries')
                ->where('status', 'delivered')
                ->count()
        );
    }

    private function relay(
        ExecutionEventPublisher $publisher
    ): ExecutionEventRelay {
        return new ExecutionEventRelay(
            $publisher,
            app(OperationalIncidents::class)
        );
    }
}
