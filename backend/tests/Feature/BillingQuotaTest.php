<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Workflow;
use App\Services\Automation\Triggers\TriggerManager;
use App\Services\Execution\ExecutionEngine;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;

class BillingQuotaTest extends AutomationTestCase
{
    private function startRun(Workflow $workflow, User $user, ?string $key = null): TestResponse
    {
        return $this->actingAs($user, 'api')->postJson(
            "/api/v1/workflows/{$workflow->id}/executions",
            ['input' => []],
            [
                'X-Organization-Id' => $workflow->organization_id,
                'Idempotency-Key' => $key ?? (string) Str::uuid(),
            ]
        );
    }

    private function limit(int $runs): void
    {
        DB::table('billing_plans')->where('code', 'trial')
            ->update(['execution_limit' => $runs]);
    }

    private function used(): int
    {
        return (int) DB::table('billing_usage_months')->sum('execution_count');
    }

    public function test_a_run_counts_once_and_a_replay_not_at_all(): void
    {
        [$user, , $workflow] = $this->publishedWorkflow();
        $key = (string) Str::uuid();

        $this->startRun($workflow, $user, $key)->assertAccepted();
        $this->assertSame(1, $this->used());

        // Still answered when the limit is reached.
        $this->limit(1);
        $this->startRun($workflow, $user, $key)->assertOk();
        $this->assertSame(1, $this->used());
    }

    public function test_runs_stop_at_the_limit_until_the_next_month(): void
    {
        $this->travelTo(now()->startOfMonth()->addMonth()->subDay());
        [$user, , $workflow] = $this->publishedWorkflow();
        [$other, , $theirs] = $this->publishedWorkflow();
        $this->limit(1);

        $this->startRun($workflow, $user)->assertAccepted();
        $this->startRun($workflow, $user)->assertTooManyRequests()
            ->assertJsonPath('message', 'Monthly workflow execution quota exceeded.');
        $this->assertDatabaseCount('workflow_executions', 1);

        // Each organization has its own.
        $this->startRun($theirs, $other)->assertAccepted();

        $this->travel(2)->days();
        $this->startRun($workflow, $user)->assertAccepted();
    }

    public function test_a_run_needs_a_trial_or_plan(): void
    {
        [$user, , $workflow] = $this->publishedWorkflow();
        $this->travel(15)->days();

        $this->startRun($workflow, $user)->assertPaymentRequired();
        $this->assertDatabaseCount('workflow_executions', 0);
        $this->assertSame(0, $this->used());
    }

    public function test_a_run_that_cannot_start_is_not_counted(): void
    {
        [$user, , $workflow] = $this->publishedWorkflow('webhook');

        $this->startRun($workflow, $user)->assertConflict();
        $this->assertSame(0, $this->used());
    }

    #[DataProvider('refusals')]
    public function test_a_schedule_skips_a_refused_run_and_goes_on(
        int $days,
        int $limit,
        string $error
    ): void {
        [$user, , $workflow] = $this->publishedWorkflow('schedule');
        $manager = app(TriggerManager::class);
        $trigger = $manager->configure($workflow, $user, 'schedule', '* * * * *')['trigger'];
        $this->travel($days)->days();
        $this->limit($limit);

        $this->artisan('workflow:dispatch-scheduled')->assertSuccessful();
        $trigger->refresh();

        $this->assertTrue($trigger->enabled);
        $this->assertSame($error, $trigger->last_error);
        $this->assertNull($trigger->last_run_at);
        // Not the same run again.
        $this->assertTrue($trigger->next_run_at->isFuture());
        $this->assertFalse($manager->runDue($trigger->id));
        $this->assertDatabaseCount('workflow_executions', 0);

        // Once it is allowed, the next one starts.
        $this->limit(5);
        DB::table('organization_billing')->update(['trial_ends_at' => now()->addDay()]);
        $this->travel(61)->seconds();

        $this->assertTrue($manager->runDue($trigger->id));
        $this->assertNull($trigger->fresh()->last_error);
        $this->assertSame(1, $this->used());
    }

    public static function refusals(): array
    {
        return [
            'no plan' => [15, 5, 'subscription_required'],
            'limit reached' => [1, 0, 'execution_limit_reached'],
        ];
    }

    public function test_every_way_to_start_uses_the_same_quota(): void
    {
        foreach (['manual', 'webhook', 'schedule'] as $type) {
            [$user, , $workflow] = $this->publishedWorkflow($type);
            app(ExecutionEngine::class)->start($workflow, $user, [], (string) Str::uuid(), $type);
        }

        $this->assertSame(3, $this->used());
    }
}
