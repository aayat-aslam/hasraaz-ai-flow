<?php

namespace Tests\Unit\Billing;

use App\Services\Billing\BillingMoney;
use PHPUnit\Framework\TestCase;

final class BillingMoneyTest extends TestCase
{
    public function test_cost_uses_integer_micros(): void
    {
        $this->assertSame(
            2000,
            BillingMoney::tokenCost(
                1000,
                2000000
            )
        );
    }

    public function test_cost_rounds_up(): void
    {
        $this->assertSame(
            1,
            BillingMoney::tokenCost(1, 1)
        );
    }

    public function test_zero_usage_has_zero_cost(): void
    {
        $this->assertSame(
            0,
            BillingMoney::tokenCost(0, 2000000)
        );
    }

    public function test_input_and_output_costs_are_added(): void
    {
        $this->assertSame(
            6000,
            BillingMoney::totalCost(
                1000,
                1000,
                2000000,
                4000000
            )
        );
    }

    public function test_negative_values_are_rejected(): void
    {
        $this->expectException(
            \InvalidArgumentException::class
        );

        BillingMoney::tokenCost(-1, 100);
    }

    public function test_overflow_is_rejected(): void
    {
        $this->expectException(
            \OverflowException::class
        );

        BillingMoney::tokenCost(
            PHP_INT_MAX,
            2
        );
    }
}
