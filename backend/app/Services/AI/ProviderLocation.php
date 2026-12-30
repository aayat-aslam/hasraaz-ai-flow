<?php

namespace App\Services\AI;

use App\Exceptions\AI\ProviderRequestException;

/**
 * Microsoft and AWS give each customer or region its own host name. The
 * location becomes part of that name, so nothing but a plain name is allowed.
 */
class ProviderLocation
{
    private const PATTERNS = [
        // Azure resource name.
        'microsoft' => '/^[A-Za-z0-9](?:[A-Za-z0-9-]{0,62}[A-Za-z0-9])\z/',

        // AWS region. The Chinese regions use another domain.
        'aws' => '/^(?!cn-)[a-z]{2}(?:-[a-z]{2,12}){1,2}-[0-9]{1,2}\z/',
    ];

    public static function rules(mixed $provider): array
    {
        $pattern = is_string($provider)
            ? (self::PATTERNS[$provider] ?? null)
            : null;

        return $pattern === null
            ? ['prohibited']
            : ['required', 'string', 'max:64', "regex:{$pattern}"];
    }

    public static function messages(mixed $provider): array
    {
        return $provider === 'aws'
            ? [
                'location.required' => 'Enter the AWS region.',
                'location.regex' => 'Enter an AWS region such as us-east-1.',
            ]
            : [
                'location.required' => 'Enter the Azure resource name.',
                'location.regex' => 'Enter only the Azure resource name, without https:// or the domain.',
                'location.prohibited' => 'This provider has no location.',
            ];
    }

    /** Checked again when it is used, whatever was stored. */
    public static function require(string $provider, ?string $location): string
    {
        if (
            $location === null
            || ! preg_match(self::PATTERNS[$provider], $location)
        ) {
            throw new ProviderRequestException(
                'rejected',
                'provider_location_missing'
            );
        }

        return $location;
    }
}
