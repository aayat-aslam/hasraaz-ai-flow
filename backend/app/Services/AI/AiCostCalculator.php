<?php

namespace App\Services\AI;

class AiCostCalculator
{
    public static function calculate(
        ?int $inputTokens,

        ?int $outputTokens,

        ?int $inputPrice,

        ?int $outputPrice
    ): ?int {
        if (
            $inputTokens === null ||
            $outputTokens === null ||
            $inputPrice === null ||
            $outputPrice === null
        ) {
            return null;
        }

        return intdiv(
            ($inputTokens * $inputPrice)
            + ($outputTokens * $outputPrice)
            + 500000,
            1000000
        );
    }
}
