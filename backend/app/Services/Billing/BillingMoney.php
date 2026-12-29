<?php

namespace App\Services\Billing;

use InvalidArgumentException;
use OverflowException;

final class BillingMoney
{
    public static function tokenCost(
        int $tokens,
        int $priceMicrosPerMillion
    ): int {
        if ($tokens < 0 || $priceMicrosPerMillion < 0) {
            throw new InvalidArgumentException(
                'Negative usage or pricing is invalid.'
            );
        }

        if ($tokens === 0 || $priceMicrosPerMillion === 0) {
            return 0;
        }

        if (
            $tokens > intdiv(
                PHP_INT_MAX,
                $priceMicrosPerMillion
            )
        ) {
            throw new OverflowException(
                'AI cost calculation overflow.'
            );
        }

        $product = $tokens * $priceMicrosPerMillion;

        return intdiv($product, 1000000)
            + (($product % 1000000) > 0 ? 1 : 0);
    }

    public static function totalCost(
        int $inputTokens,
        int $outputTokens,
        int $inputPrice,
        int $outputPrice
    ): int {
        $input = self::tokenCost(
            $inputTokens,
            $inputPrice
        );

        $output = self::tokenCost(
            $outputTokens,
            $outputPrice
        );

        if ($input > PHP_INT_MAX - $output) {
            throw new OverflowException(
                'AI total cost overflow.'
            );
        }

        return $input + $output;
    }
}
