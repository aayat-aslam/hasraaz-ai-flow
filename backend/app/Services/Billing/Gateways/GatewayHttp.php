<?php

namespace App\Services\Billing\Gateways;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

final class GatewayHttp
{
    public function stripe(): PendingRequest
    {
        $secret = config('billing.stripe.secret');

        if (! $secret) {
            throw new RuntimeException(
                'Stripe is not configured.'
            );
        }

        return Http::baseUrl('https://api.stripe.com/v1')
            ->withBasicAuth($secret, '')
            ->withHeaders([
                'Stripe-Version' => config('billing.stripe.api_version'),
            ])
            ->acceptJson()
            ->asForm()
            ->withoutRedirecting()
            ->connectTimeout(3)
            ->timeout(10);
    }

    public function razorpay(): PendingRequest
    {
        $id = config('billing.razorpay.key_id');

        $secret = config('billing.razorpay.key_secret');

        if (! $id || ! $secret) {
            throw new RuntimeException(
                'Razorpay is not configured.'
            );
        }

        return Http::baseUrl('https://api.razorpay.com/v1')
            ->withBasicAuth($id, $secret)
            ->acceptJson()
            ->asJson()
            ->withoutRedirecting()
            ->connectTimeout(3)
            ->timeout(10);
    }

    public function id(string $value): string
    {
        if (
            ! preg_match('/^[a-zA-Z0-9_]{1,200}$/', $value)
        ) {
            throw new RuntimeException(
                'Invalid provider resource identifier.'
            );
        }

        return $value;
    }

    public function trustedUrl(
        ?string $url,
        array $hosts
    ): ?string {
        if (! $url) {
            return null;
        }

        $parts = parse_url($url);

        if (
            ! $parts
            || ($parts['scheme'] ?? '') !== 'https'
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
                'Untrusted provider URL.'
            );
        }

        return $url;
    }

    public function requireMatch(bool $condition): void
    {
        if (! $condition) {
            throw new RuntimeException(
                'Provider billing resource mismatch.'
            );
        }
    }
}
