<?php

namespace App\Services\Billing;

use App\Contracts\Billing\BillingGateway;
use App\Services\Billing\Gateways\RazorpayBillingGateway;
use App\Services\Billing\Gateways\StripeBillingGateway;
use InvalidArgumentException;

class BillingGatewayRegistry
{
    public function resolve(string $provider): BillingGateway
    {
        return match ($provider) {
            'stripe' => app(StripeBillingGateway::class),

            'razorpay' => app(RazorpayBillingGateway::class),

            default => throw new InvalidArgumentException(
                'Unsupported billing provider.'
            ),
        };
    }
}
