<?php

namespace Tests\Unit\Billing;

use App\Services\Billing\BillingUsage;
use PHPUnit\Framework\TestCase;

class BillingCostTest extends TestCase
{
    public function test_calculates_integer_cost(): void
    {
        $this->assertSame(
            2000,
            BillingUsage::cost(1000, 2000000)
        );
    }

    public function test_cost_rounding_is_conservative(): void
    {
        $this->assertSame(
            1,
            BillingUsage::cost(1, 1)
        );
    }

    public function test_zero_usage_has_zero_cost(): void
    {
        $this->assertSame(
            0,
            BillingUsage::cost(0, 2000000)
        );
    }

    public function test_negative_tokens_are_rejected(): void
    {
        $this->expectException(
            \InvalidArgumentException::class
        );

        BillingUsage::cost(-1, 1000000);
    }
}
