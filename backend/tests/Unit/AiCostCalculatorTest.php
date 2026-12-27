<?php

namespace Tests\Unit;

use App\Services\AI\AiCostCalculator;
use PHPUnit\Framework\TestCase;

class AiCostCalculatorTest extends TestCase
{
    public function test_cost_is_calculated_in_microdollars(): void
    {
        $cost = AiCostCalculator::calculate(
            inputTokens: 1000,

            outputTokens: 500,

            inputPrice: 2000000,

            outputPrice: 8000000
        );

        $this->assertSame(6000, $cost);
    }

    public function test_missing_pricing_returns_unknown(): void
    {
        $cost = AiCostCalculator::calculate(
            1000,
            500,
            null,
            null
        );

        $this->assertNull($cost);
    }
}
