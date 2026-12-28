<?php

namespace Tests\Feature\Billing;

use App\Services\Billing\BillingAccounts;
use App\Services\Billing\BillingUsage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;

class BillingUsageTest extends BillingTestCase
{
    public function test_new_organization_has_trial(): void
    {
        [, $org] = $this->organization();

        $result = DB::transaction(function () use ($org) {
            $accounts = app(BillingAccounts::class);

            return $accounts->entitlement(
                $accounts->lock($org)
            );
        });

        $this->assertSame('trialing', $result['status']);

        $this->assertSame(
            'trial',
            $result['plan']->code
        );
    }

    public function test_execution_reservation_is_counted(): void
    {
        [, $org] = $this->organization();

        $usage = app(BillingUsage::class);

        DB::transaction(
            fn () => $usage->reserveExecution($org)
        );

        $this->assertSame(
            1,
            $usage->current($org)['execution_count']
        );
    }

    public function test_execution_quota_cannot_be_exceeded(): void
    {
        [, $org] = $this->organization();

        DB::table('billing_plans')
            ->where('code', 'trial')
            ->update(['execution_limit' => 1]);

        $usage = app(BillingUsage::class);

        DB::transaction(
            fn () => $usage->reserveExecution($org)
        );

        try {
            DB::transaction(
                fn () => $usage->reserveExecution($org)
            );

            $this->fail('Expected quota rejection.');
        } catch (HttpException $e) {
            $this->assertSame(429, $e->getStatusCode());
        }

        $this->assertSame(
            1,
            $usage->current($org)['execution_count']
        );
    }

    public function test_reservation_rolls_back(): void
    {
        [, $org] = $this->organization();

        $usage = app(BillingUsage::class);

        try {
            DB::transaction(function () use ($usage, $org) {
                $usage->reserveExecution($org);

                throw new \RuntimeException('Rollback');
            });
        } catch (\RuntimeException) {
        }

        $this->assertSame(
            0,
            $usage->current($org)['execution_count']
        );
    }

    public function test_expired_trial_blocks_execution(): void
    {
        [, $org] = $this->organization();

        DB::table('billing_accounts')
            ->where('organization_id', $org)
            ->update(['trial_ends_at' => now()->subDay()]);

        try {
            DB::transaction(
                fn () => app(BillingUsage::class)
                    ->reserveExecution($org)
            );

            $this->fail('Expected billing rejection.');
        } catch (HttpException $e) {
            $this->assertSame(402, $e->getStatusCode());
        }
    }

    public function test_ai_reservation_is_idempotent(): void
    {
        [, $org] = $this->organization();

        $usage = app(BillingUsage::class);
        $node = (string) Str::uuid();

        for ($i = 0; $i < 2; $i++) {
            DB::transaction(
                fn () => $usage->reserveAi(
                    $org,
                    $node,
                    100,
                    200,
                    1000000,
                    2000000
                )
            );
        }

        $this->assertSame(
            300,
            $usage->current($org)['ai_reserved_tokens']
        );
    }

    public function test_ai_settlement_is_idempotent(): void
    {
        [, $org] = $this->organization();

        $usage = app(BillingUsage::class);

        $node = (string) Str::uuid();

        DB::transaction(
            fn () => $usage->reserveAi(
                $org, $node, 100, 200, 1000000, 2000000
            )
        );

        for ($i = 0; $i < 2; $i++) {
            DB::transaction(
                fn () => $usage->settleAi(
                    $org, $node, 80, 120
                )
            );
        }

        $current = $usage->current($org);

        $this->assertSame(0, $current['ai_reserved_tokens']);

        $this->assertSame(200, $current['ai_used_tokens']);

        $this->assertSame(
            320,
            $current['ai_used_cost_micros']
        );
    }

    public function test_unknown_ai_usage_remains_reserved(): void
    {
        [, $org] = $this->organization();

        $usage = app(BillingUsage::class);
        $node = (string) Str::uuid();

        DB::transaction(function () use ($usage, $org, $node) {
            $usage->reserveAi(
                $org, $node, 100, 200, 1000000, 2000000
            );

            $usage->settleAi(
                $org, $node, null, null
            );
        });

        $this->assertSame(
            300,
            $usage->current($org)['ai_reserved_tokens']
        );

        $this->assertDatabaseHas(
            'billing_ai_reservations',
            [
                'node_execution_id' => $node,
                'status' => 'unknown',
            ]
        );
    }

    public function test_ai_cost_limit_is_enforced(): void
    {
        [, $org] = $this->organization();

        DB::table('billing_plans')
            ->where('code', 'trial')
            ->update(['ai_cost_limit_micros' => 10]);

        try {
            DB::transaction(
                fn () => app(BillingUsage::class)->reserveAi(
                    $org,
                    (string) Str::uuid(),
                    100,
                    200,
                    1000000,
                    2000000
                )
            );

            $this->fail('Expected cost limit rejection.');
        } catch (HttpException $e) {
            $this->assertSame(429, $e->getStatusCode());
        }
    }

    public function test_usage_is_isolated_by_organization(): void
    {
        [, $first] = $this->organization();
        [, $second] = $this->organization();

        $usage = app(BillingUsage::class);

        DB::transaction(
            fn () => $usage->reserveExecution($first)
        );

        $this->assertSame(
            1,
            $usage->current($first)['execution_count']
        );

        $this->assertSame(
            0,
            $usage->current($second)['execution_count']
        );
    }

    public function test_monthly_usage_resets(): void
    {
        [, $org] = $this->organization();

        $usage = app(BillingUsage::class);

        DB::transaction(
            fn () => $usage->reserveExecution($org)
        );

        $this->travelTo(
            now('UTC')->addMonth()->startOfMonth()
        );

        $this->assertSame(
            0,
            $usage->current($org)['execution_count']
        );

        $this->travelBack();
    }
}
