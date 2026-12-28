<?php

namespace App\Services\Billing;

use RuntimeException;

class BillingUrls
{
    public static function safe(
        ?string $url,
        string $provider
    ): ?string {
        if (! $url) {
            return null;
        }

        $parts = parse_url($url);

        $hosts = match ($provider) {
            'stripe' => [
                'checkout.stripe.com',
                'invoice.stripe.com',
                'pay.stripe.com',
            ],
            'razorpay' => [
                'rzp.io',
                'rzp.in',
                'razorpay.com',
            ],
            default => [],
        };

        if (
            ! $parts
            || ($parts['scheme'] ?? null) !== 'https'
            || ! in_array(
                strtolower($parts['host'] ?? ''),
                $hosts,
                true
            )
            || isset($parts['user'])
            || isset($parts['pass'])
            || (
                isset($parts['port'])
                && $parts['port'] !== 443
            )
        ) {
            throw new RuntimeException(
                'Unapproved provider URL.'
            );
        }

        return $url;
    }
}
