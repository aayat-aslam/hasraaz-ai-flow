<?php

namespace App\Services\Billing;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use LogicException;

// Not final: the demo data command replaces it.
class BillingUsage
{
    public function __construct(
        private BillingAccounts $accounts,
        private BillingEntitlements $entitlements,
    ) {}

    public function period(): string
    {
        return CarbonImmutable::now('UTC')
            ->startOfMonth()
            ->toDateString();
    }

    private function monthQuery(
        string $organizationId,
        string $period
    ) {
        return DB::table('billing_usage_months')
            ->where('organization_id', $organizationId)
            ->where('period_start', $period);
    }

    private function lockMonth(
        string $organizationId,
        string $period
    ): object {
        DB::table('billing_usage_months')->insertOrIgnore([
            'organization_id' => $organizationId,
            'period_start' => $period,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $this->monthQuery($organizationId, $period)
            ->lockForUpdate()
            ->firstOrFail();
    }

    private function requireTransaction(): void
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException(
                'Usage changes require an outer transaction.'
            );
        }
    }

    public function reserveExecution(
        string $organizationId
    ): void {
        $this->requireTransaction();

        $account = $this->accounts->lock($organizationId);

        $plan = $this->entitlements->requirePlan(
            $organizationId,
            $account
        );

        $period = $this->period();

        $month = $this->lockMonth(
            $organizationId,
            $period
        );

        abort_if(
            (int) $month->execution_count >=
                (int) $plan->execution_limit,
            429,
            'Monthly workflow execution quota exceeded.'
        );

        $this->monthQuery($organizationId, $period)
            ->increment('execution_count', 1, [
                'updated_at' => now(),
            ]);
    }

    /**
     * $nodeExecutionId is the ID of the subject: of a node execution, or of
     * an assistant generation. The name is from before there were two.
     */
    public function reserveAi(
        string $organizationId,
        string $nodeExecutionId,
        int $estimatedInputTokens,
        int $maxOutputTokens,
        ?int $inputPriceMicros,
        ?int $outputPriceMicros,
        string $subjectType = 'workflow_node'
    ): void {
        abort_unless(
            in_array(
                $subjectType,
                [
                    'workflow_node',
                    'assistant_generation',
                ],
                true
            ),
            422,
            'Invalid AI usage subject.'
        );

        $this->requireTransaction();

        $account = $this->accounts->lock($organizationId);

        // A logical AI call must be reserved only once.
        $existing = DB::table('billing_ai_reservations')
            ->where('node_execution_id', $nodeExecutionId)
            ->first();

        if ($existing) {
            abort_unless(
                $existing->organization_id === $organizationId
                    && $existing->subject_type === $subjectType,
                403
            );

            // A refused request was settled with nothing used. When it is
            // sent again, it needs a new reservation.
            $refused = $existing->status === 'settled'
                && (int) $existing->actual_tokens === 0;

            if (! $refused) {
                return;
            }
        }

        $plan = $this->entitlements->requirePlan(
            $organizationId,
            $account
        );

        abort_if(
            $inputPriceMicros === null
                || $outputPriceMicros === null,
            422,
            'Model pricing is required for budget enforcement.'
        );

        abort_if(
            $estimatedInputTokens < 0
                || $maxOutputTokens <= 0
                || $estimatedInputTokens > 100000000
                || $maxOutputTokens > 100000000,
            422,
            'Invalid AI token budget.'
        );

        $reservedTokens =
            $estimatedInputTokens + $maxOutputTokens;

        $reservedCost = BillingMoney::totalCost(
            $estimatedInputTokens,
            $maxOutputTokens,
            $inputPriceMicros,
            $outputPriceMicros
        );

        $period = $this->period();

        $month = $this->lockMonth(
            $organizationId,
            $period
        );

        $totalTokens =
            (int) $month->ai_tokens_used
            + (int) $month->ai_tokens_reserved
            + $reservedTokens;

        $totalCost =
            (int) $month->ai_cost_used_micros
            + (int) $month->ai_cost_reserved_micros
            + $reservedCost;

        abort_if(
            $totalTokens > (int) $plan->ai_token_limit,
            429,
            'Monthly AI token quota exceeded.'
        );

        abort_if(
            $totalCost > (int) $plan->ai_cost_limit_micros,
            429,
            'Monthly estimated AI cost budget exceeded.'
        );

        DB::table('billing_ai_reservations')->updateOrInsert([
            'node_execution_id' => $nodeExecutionId,
        ], [
            'organization_id' => $organizationId,
            'subject_type' => $subjectType,
            'period_start' => $period,

            'reserved_tokens' => $reservedTokens,
            'reserved_cost_micros' => $reservedCost,

            'input_price_micros' => $inputPriceMicros,
            'output_price_micros' => $outputPriceMicros,
            'actual_tokens' => null,
            'actual_cost_micros' => null,
            'status' => 'reserved',

            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->monthQuery($organizationId, $period)->update([
            'ai_tokens_reserved' => (int) $month->ai_tokens_reserved
                + $reservedTokens,

            'ai_cost_reserved_micros' => (int) $month->ai_cost_reserved_micros
                + $reservedCost,

            'updated_at' => now(),
        ]);
    }

    public function settleAi(
        string $organizationId,
        string $nodeExecutionId,
        ?int $actualInputTokens,
        ?int $actualOutputTokens,
        string $subjectType = 'workflow_node'
    ): void {
        $this->requireTransaction();

        $this->accounts->lock($organizationId);

        $reservation = DB::table('billing_ai_reservations')
            ->where('node_execution_id', $nodeExecutionId)
            ->where('organization_id', $organizationId)
            ->where('subject_type', $subjectType)
            ->lockForUpdate()
            ->first();

        if (! $reservation) {
            // The request was sent before billing existed. Throwing would lose
            // an answer that is already paid for.
            report(new LogicException('Missing AI reservation.'));

            return;
        }

        if ($reservation->status === 'settled') {
            return;
        }

        // Missing usage is not treated as zero-cost usage.
        if (
            $actualInputTokens === null
            || $actualOutputTokens === null
        ) {
            DB::table('billing_ai_reservations')
                ->where('node_execution_id', $nodeExecutionId)
                ->update([
                    'status' => 'unknown',
                    'updated_at' => now(),
                ]);

            return;
        }

        if (
            $actualInputTokens < 0
            || $actualOutputTokens < 0
        ) {
            throw new LogicException('Invalid provider token usage.');
        }

        $actualTokens =
            $actualInputTokens + $actualOutputTokens;

        $actualCost = BillingMoney::totalCost(
            $actualInputTokens,
            $actualOutputTokens,
            (int) $reservation->input_price_micros,
            (int) $reservation->output_price_micros
        );

        // Reconcile against the ORIGINAL reservation month.
        $period = $reservation->period_start;

        $month = $this->lockMonth(
            $organizationId,
            $period
        );

        $this->monthQuery($organizationId, $period)->update([
            'ai_tokens_reserved' => (int) $month->ai_tokens_reserved
                - (int) $reservation->reserved_tokens,

            'ai_cost_reserved_micros' => (int) $month->ai_cost_reserved_micros
                - (int) $reservation->reserved_cost_micros,

            'ai_tokens_used' => (int) $month->ai_tokens_used
                + $actualTokens,

            'ai_cost_used_micros' => (int) $month->ai_cost_used_micros
                + $actualCost,

            'updated_at' => now(),
        ]);

        DB::table('billing_ai_reservations')
            ->where('node_execution_id', $nodeExecutionId)
            ->update([
                'actual_tokens' => $actualTokens,
                'actual_cost_micros' => $actualCost,
                'status' => 'settled',
                'updated_at' => now(),
            ]);
    }

    public function current(string $organizationId): array
    {
        $period = $this->period();

        $month = $this->monthQuery(
            $organizationId,
            $period
        )->first();

        return [
            'period_start' => $period,

            'period_end' => CarbonImmutable::parse(
                $period,
                'UTC'
            )->addMonth()->toDateString(),

            'execution_count' => (int) ($month->execution_count ?? 0),

            'ai_tokens_used' => (int) ($month->ai_tokens_used ?? 0),

            'ai_tokens_reserved' => (int) ($month->ai_tokens_reserved ?? 0),

            'ai_cost_used_micros' => (int) ($month->ai_cost_used_micros ?? 0),

            'ai_cost_reserved_micros' => (int) ($month->ai_cost_reserved_micros ?? 0),
        ];
    }
}
