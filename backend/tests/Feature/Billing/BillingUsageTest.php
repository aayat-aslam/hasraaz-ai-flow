<?php

namespace Tests\Feature\Billing;

use App\Models\User;
use App\Services\Billing\BillingAccounts;
use App\Services\Billing\BillingUsage;
use App\Services\OrganizationService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\TestCase;

final class BillingUsageTest extends TestCase
{
    use RefreshDatabase;

    private function organization(): string
    {
        // A new organization needs the owner role.
        $this->seed(RolePermissionSeeder::class);

        $user = User::factory()->create();

        app(OrganizationService::class)->createForUser(
            $user,
            'Billing Test '.Str::random(8)
        );

        $id = DB::table('organization_members')
            ->where('user_id', $user->id)
            ->value('organization_id');

        app(BillingAccounts::class)->initialize($id);

        return $id;
    }

    public function test_trial_account_is_created(): void
    {
        $organizationId = $this->organization();

        $this->assertDatabaseHas(
            'organization_billing',
            [
                'organization_id' => $organizationId,
            ]
        );
    }

    public function test_execution_consumes_one_quota_unit(): void
    {
        $organizationId = $this->organization();

        $service = app(BillingUsage::class);

        DB::transaction(
            fn () => $service->reserveExecution(
                $organizationId
            )
        );

        $this->assertSame(
            1,
            $service->current(
                $organizationId
            )['execution_count']
        );
    }

    public function test_execution_quota_is_enforced(): void
    {
        $organizationId = $this->organization();

        DB::table('billing_plans')
            ->where('code', 'trial')
            ->update(['execution_limit' => 1]);

        $service = app(BillingUsage::class);

        DB::transaction(
            fn () => $service->reserveExecution(
                $organizationId
            )
        );

        try {
            DB::transaction(
                fn () => $service->reserveExecution(
                    $organizationId
                )
            );

            $this->fail('Expected quota rejection.');
        } catch (HttpExceptionInterface $exception) {
            $this->assertSame(
                429,
                $exception->getStatusCode()
            );
        }

        $this->assertSame(
            1,
            $service->current(
                $organizationId
            )['execution_count']
        );
    }

    public function test_expired_trial_blocks_execution(): void
    {
        $organizationId = $this->organization();

        DB::table('organization_billing')
            ->where(
                'organization_id',
                $organizationId
            )
            ->update([
                'trial_ends_at' => now()->subDay(),
            ]);

        try {
            DB::transaction(
                fn () => app(BillingUsage::class)
                    ->reserveExecution($organizationId)
            );

            $this->fail('Expected subscription requirement.');
        } catch (HttpExceptionInterface $exception) {
            $this->assertSame(
                402,
                $exception->getStatusCode()
            );
        }
    }

    public function test_execution_rollback_releases_quota(): void
    {
        $organizationId = $this->organization();

        $service = app(BillingUsage::class);

        try {
            DB::transaction(function () use (
                $service,
                $organizationId
            ) {
                $service->reserveExecution(
                    $organizationId
                );

                throw new \RuntimeException(
                    'Simulated execution failure.'
                );
            });
        } catch (\RuntimeException) {
            // Expected.
        }

        $this->assertSame(
            0,
            $service->current(
                $organizationId
            )['execution_count']
        );
    }

    public function test_ai_reservation_is_idempotent(): void
    {
        $organizationId = $this->organization();

        $nodeId = (string) Str::uuid();

        $service = app(BillingUsage::class);

        for ($i = 0; $i < 2; $i++) {
            DB::transaction(
                fn () => $service->reserveAi(
                    $organizationId,
                    $nodeId,
                    100,
                    200,
                    1000000,
                    2000000
                )
            );
        }

        $usage = $service->current(
            $organizationId
        );

        $this->assertSame(
            300,
            $usage['ai_tokens_reserved']
        );

        $this->assertDatabaseCount(
            'billing_ai_reservations',
            1
        );
    }

    public function test_ai_settlement_is_idempotent(): void
    {
        $organizationId = $this->organization();

        $nodeId = (string) Str::uuid();

        $service = app(BillingUsage::class);

        DB::transaction(
            fn () => $service->reserveAi(
                $organizationId,
                $nodeId,
                100,
                200,
                1000000,
                2000000
            )
        );

        for ($i = 0; $i < 2; $i++) {
            DB::transaction(
                fn () => $service->settleAi(
                    $organizationId,
                    $nodeId,
                    80,
                    120
                )
            );
        }

        $usage = $service->current(
            $organizationId
        );

        $this->assertSame(
            200,
            $usage['ai_tokens_used']
        );

        $this->assertSame(
            0,
            $usage['ai_tokens_reserved']
        );

        $this->assertSame(
            320,
            $usage['ai_cost_used_micros']
        );
    }

    private function assertRefused(int $status, callable $change): void
    {
        try {
            DB::transaction($change);
        } catch (HttpExceptionInterface $exception) {
            $this->assertSame($status, $exception->getStatusCode());

            return;
        }

        $this->fail('It was accepted.');
    }

    public function test_assistant_usage_counts_and_stays_apart_from_nodes(): void
    {
        $organizationId = $this->organization();
        $id = (string) Str::uuid();
        $service = app(BillingUsage::class);
        $reserve = fn (string ...$type) => $service->reserveAi(
            $organizationId, $id, 100, 200, 1000000, 2000000, ...$type
        );

        $this->assertRefused(422, fn () => $reserve('something_else'));

        DB::transaction(fn () => $reserve('assistant_generation'));
        DB::transaction(fn () => $reserve('assistant_generation'));

        $this->assertSame('assistant_generation', DB::table('billing_ai_reservations')->sole()->subject_type);
        $this->assertSame(300, $service->current($organizationId)['ai_tokens_reserved']);

        // The same ID as a node is something else.
        $this->assertRefused(403, fn () => $reserve());
        DB::transaction(fn () => $service->settleAi($organizationId, $id, 80, 120));
        $this->assertSame('reserved', DB::table('billing_ai_reservations')->sole()->status);

        DB::transaction(fn () => $service->settleAi($organizationId, $id, 80, 120, 'assistant_generation'));
        $this->assertSame('settled', DB::table('billing_ai_reservations')->sole()->status);
        $this->assertSame(200, $service->current($organizationId)['ai_tokens_used']);
        $this->assertSame(0, $service->current($organizationId)['ai_tokens_reserved']);
    }

    public function test_node_usage_is_the_default(): void
    {
        $organizationId = $this->organization();

        DB::transaction(fn () => app(BillingUsage::class)->reserveAi(
            $organizationId, (string) Str::uuid(), 100, 200, 1000000, 2000000
        ));

        $this->assertDatabaseHas('billing_ai_reservations', ['subject_type' => 'workflow_node']);
    }

    public function test_unknown_provider_usage_remains_reserved(): void
    {
        $organizationId = $this->organization();

        $nodeId = (string) Str::uuid();

        $service = app(BillingUsage::class);

        DB::transaction(function () use (
            $service,
            $organizationId,
            $nodeId
        ) {
            $service->reserveAi(
                $organizationId,
                $nodeId,
                100,
                200,
                1000000,
                2000000
            );

            $service->settleAi(
                $organizationId,
                $nodeId,
                null,
                null
            );
        });

        $this->assertSame(
            300,
            $service->current(
                $organizationId
            )['ai_tokens_reserved']
        );

        $this->assertDatabaseHas(
            'billing_ai_reservations',
            [
                'node_execution_id' => $nodeId,
                'status' => 'unknown',
            ]
        );
    }

    public function test_ai_token_limit_is_enforced(): void
    {
        $organizationId = $this->organization();

        DB::table('billing_plans')
            ->where('code', 'trial')
            ->update(['ai_token_limit' => 10]);

        try {
            DB::transaction(
                fn () => app(BillingUsage::class)->reserveAi(
                    $organizationId,
                    (string) Str::uuid(),
                    100,
                    100,
                    1000000,
                    1000000
                )
            );

            $this->fail('Expected token quota rejection.');
        } catch (HttpExceptionInterface $exception) {
            $this->assertSame(
                429,
                $exception->getStatusCode()
            );
        }

        $this->assertDatabaseCount(
            'billing_ai_reservations',
            0
        );
    }

    public function test_ai_cost_limit_is_enforced(): void
    {
        $organizationId = $this->organization();

        DB::table('billing_plans')
            ->where('code', 'trial')
            ->update([
                'ai_cost_limit_micros' => 1,
            ]);

        try {
            DB::transaction(
                fn () => app(BillingUsage::class)->reserveAi(
                    $organizationId,
                    (string) Str::uuid(),
                    10,
                    10,
                    1000000,
                    1000000
                )
            );

            $this->fail('Expected cost quota rejection.');
        } catch (HttpExceptionInterface $exception) {
            $this->assertSame(
                429,
                $exception->getStatusCode()
            );
        }
    }

    public function test_month_rollover_does_not_modify_old_usage(): void
    {
        $organizationId = $this->organization();

        $service = app(BillingUsage::class);

        DB::transaction(
            fn () => $service->reserveExecution(
                $organizationId
            )
        );

        $oldPeriod = $service->period();

        $this->travelTo(
            now()->utc()->startOfMonth()->addMonth()
        );

        $this->assertSame(
            0,
            $service->current(
                $organizationId
            )['execution_count']
        );

        $this->assertDatabaseHas(
            'billing_usage_months',
            [
                'organization_id' => $organizationId,
                'period_start' => $oldPeriod,
                'execution_count' => 1,
            ]
        );

        $this->travelBack();
    }

    public function test_usage_is_isolated_by_organization(): void
    {
        $first = $this->organization();
        $second = $this->organization();
        $service = app(BillingUsage::class);

        DB::transaction(
            fn () => $service->reserveExecution($first)
        );

        $this->assertSame(1, $service->current($first)['execution_count']);
        $this->assertSame(0, $service->current($second)['execution_count']);
    }

    public function test_usage_is_settled_in_the_month_it_was_reserved(): void
    {
        // The trial must still run when the month ends.
        $this->travelTo(now()->utc()->endOfMonth()->subDay());

        $organizationId = $this->organization();
        $nodeId = (string) Str::uuid();
        $service = app(BillingUsage::class);

        $this->travelTo(now()->utc()->endOfMonth());

        DB::transaction(
            fn () => $service->reserveAi(
                $organizationId, $nodeId, 100, 200, 1000000, 2000000
            )
        );

        $oldPeriod = $service->period();

        $this->travel(1)->minutes();

        DB::transaction(
            fn () => $service->settleAi($organizationId, $nodeId, 80, 120)
        );

        $this->assertNotSame($oldPeriod, $service->period());
        $this->assertSame(0, $service->current($organizationId)['ai_tokens_used']);
        $this->assertDatabaseHas('billing_usage_months', [
            'organization_id' => $organizationId,
            'period_start' => $oldPeriod,
            'ai_tokens_used' => 200,
            'ai_tokens_reserved' => 0,
            'ai_cost_used_micros' => 320,
        ]);
    }

    public function test_usage_changes_need_a_transaction(): void
    {
        // The test itself runs in one.
        DB::rollBack();

        try {
            app(BillingUsage::class)->reserveExecution((string) Str::uuid());
            $this->fail('It must not run outside of a transaction.');
        } catch (\LogicException $exception) {
            $this->assertSame(
                'Usage changes require an outer transaction.',
                $exception->getMessage()
            );
        } finally {
            DB::beginTransaction();
        }
    }
}
