<?php

namespace App\Services\Billing\Gateways;

use InvalidArgumentException;

final class GatewayRegistry
{
    public function resolve(string $provider): BillingGateway
    {
        return match ($provider) {
            'stripe' => app(StripeGateway::class),

            'razorpay' => app(RazorpayGateway::class),

            default => throw new InvalidArgumentException(
                'Unknown billing provider.'
            ),
        };
    }
}
