<?php

namespace App\Services\Billing;

use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use LogicException;

class BillingUsage
{
    public function __construct(
        private readonly BillingAccounts $accounts
    ) {}

    public function period(): string
    {
        return now('UTC')->startOfMonth()->toDateString();
    }

    private function query(string $org, string $period)
    {
        return DB::table('billing_usage_months')
            ->where('organization_id', $org)
            ->where('period', $period);
    }

    private function lockMonth(
        string $org,
        string $period
    ): object {
        DB::table('billing_usage_months')->insertOrIgnore([
            'organization_id' => $org,
            'period' => $period,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $this->query($org, $period)
            ->lockForUpdate()
            ->first();
    }

    public function reserveExecution(string $org): void
    {
        $account = $this->accounts->lock($org);

        $plan = $this->accounts->requireEntitlement($account);

        $period = $this->period();

        $usage = $this->lockMonth($org, $period);

        abort_if(
            $usage->execution_count >= $plan->execution_limit,
            429,
            'Monthly workflow execution limit exceeded.'
        );

        $this->query($org, $period)->increment(
            'execution_count',
            1,
            ['updated_at' => now()]
        );
    }

    public static function cost(
        int $tokens,
        int $priceMicrosPerMillion
    ): int {
        if ($tokens < 0 || $priceMicrosPerMillion < 0) {
            throw new InvalidArgumentException(
                'Negative AI usage or price.'
            );
        }

        if (
            $tokens > 0
            && $priceMicrosPerMillion > intdiv(
                PHP_INT_MAX,
                $tokens
            )
        ) {
            throw new InvalidArgumentException(
                'AI cost calculation overflow.'
            );
        }

        $product = $tokens * $priceMicrosPerMillion;

        return intdiv($product, 1000000)
            + ($product % 1000000 === 0 ? 0 : 1);
    }

    public function reserveAi(
        string $org,
        string $nodeExecutionId,
        int $estimatedInputTokens,
        int $maxOutputTokens,
        ?int $inputPriceMicros,
        ?int $outputPriceMicros
    ): void {
        $account = $this->accounts->lock($org);

        $existing = DB::table('billing_ai_reservations')
            ->where('node_execution_id', $nodeExecutionId)
            ->first();

        if ($existing) {
            if ($existing->organization_id !== $org) {
                throw new LogicException(
                    'AI reservation tenant mismatch.'
                );
            }

            // A refused request was settled with nothing used. When it is
            // sent again, it needs a new reservation.
            $refused = $existing->status === 'settled'
                && (int) $existing->actual_tokens === 0;

            if (! $refused) {
                return;
            }
        }

        $plan = $this->accounts->requireEntitlement($account);

        abort_if(
            $inputPriceMicros === null
            || $outputPriceMicros === null,
            422,
            'AI model pricing is not configured.'
        );

        abort_if(
            $estimatedInputTokens < 0
            || $maxOutputTokens < 1,
            422,
            'Invalid AI token reservation.'
        );

        $tokens = $estimatedInputTokens + $maxOutputTokens;

        $cost = self::cost(
            $estimatedInputTokens,
            $inputPriceMicros
        ) + self::cost(
            $maxOutputTokens,
            $outputPriceMicros
        );

        $period = $this->period();

        $usage = $this->lockMonth($org, $period);

        abort_if(
            $usage->ai_used_tokens
            + $usage->ai_reserved_tokens
            + $tokens
            > $plan->ai_token_limit,
            429,
            'Monthly AI token limit exceeded.'
        );

        abort_if(
            $usage->ai_used_cost_micros
            + $usage->ai_reserved_cost_micros
            + $cost
            > $plan->ai_cost_limit_micros,
            429,
            'Monthly AI cost allowance exceeded.'
        );

        DB::table('billing_ai_reservations')->updateOrInsert([
            'node_execution_id' => $nodeExecutionId,
        ], [
            'organization_id' => $org,
            'period' => $period,
            'reserved_tokens' => $tokens,
            'reserved_cost_micros' => $cost,
            'input_price_micros' => $inputPriceMicros,
            'output_price_micros' => $outputPriceMicros,
            'actual_tokens' => null,
            'actual_cost_micros' => null,
            'status' => 'reserved',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->query($org, $period)->update([
            'ai_reserved_tokens' => DB::raw(
                'ai_reserved_tokens + '.(int) $tokens
            ),
            'ai_reserved_cost_micros' => DB::raw(
                'ai_reserved_cost_micros + '.(int) $cost
            ),
            'updated_at' => now(),
        ]);
    }

    public function settleAi(
        string $org,
        string $nodeExecutionId,
        ?int $actualInputTokens,
        ?int $actualOutputTokens
    ): void {
        $this->accounts->lock($org);

        $reservation = DB::table('billing_ai_reservations')
            ->where('node_execution_id', $nodeExecutionId)
            ->where('organization_id', $org)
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

        $tokens = $actualInputTokens + $actualOutputTokens;

        $cost = self::cost(
            $actualInputTokens,
            $reservation->input_price_micros
        ) + self::cost(
            $actualOutputTokens,
            $reservation->output_price_micros
        );

        // Settle against the original reservation period,
        // even if the calendar month has changed.
        $period = $reservation->period;

        $usage = $this->lockMonth($org, $period);

        $this->query($org, $period)->update([
            'ai_reserved_tokens' => $usage->ai_reserved_tokens
                - $reservation->reserved_tokens,

            'ai_reserved_cost_micros' => $usage->ai_reserved_cost_micros
                - $reservation->reserved_cost_micros,

            'ai_used_tokens' => $usage->ai_used_tokens + $tokens,

            'ai_used_cost_micros' => $usage->ai_used_cost_micros + $cost,

            'updated_at' => now(),
        ]);

        DB::table('billing_ai_reservations')
            ->where('node_execution_id', $nodeExecutionId)
            ->update([
                'actual_tokens' => $tokens,
                'actual_cost_micros' => $cost,
                'status' => 'settled',
                'updated_at' => now(),
            ]);
    }

    public function current(string $org): array
    {
        $period = $this->period();

        $usage = $this->query($org, $period)->first();

        return [
            'period' => $period,
            'execution_count' => (int) ($usage->execution_count ?? 0),

            'ai_used_tokens' => (int) ($usage->ai_used_tokens ?? 0),

            'ai_reserved_tokens' => (int) ($usage->ai_reserved_tokens ?? 0),

            'ai_used_cost_micros' => (int) ($usage->ai_used_cost_micros ?? 0),

            'ai_reserved_cost_micros' => (int) ($usage->ai_reserved_cost_micros ?? 0),
        ];
    }
}
