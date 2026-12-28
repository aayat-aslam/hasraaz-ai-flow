<?php

namespace App\Services\Automation\Http;

use App\Exceptions\Execution\NodeFailedException;
use Illuminate\Validation\ValidationException;

class UrlPolicy
{
    public function host(string $url, ?array $allowedHosts = null): string
    {
        if (
            strlen($url) > 2048
            || preg_match('/[\x00-\x20\x7f\\\\]/', $url)
            || str_contains($url, '#')
        ) {
            $this->reject();
        }

        if (! preg_match(
            '~\Ahttps://([a-zA-Z0-9.-]+)(?::443)?(?:[/?].*)?\z~D',
            $url,
            $matches
        )) {
            $this->reject();
        }

        if (! filter_var($url, FILTER_VALIDATE_URL)) {
            $this->reject();
        }

        $host = strtolower($matches[1]);

        if (
            strlen($host) > 253
            || ! str_contains($host, '.')
            || str_ends_with($host, '.')
            || filter_var($host, FILTER_VALIDATE_IP)
        ) {
            $this->reject();
        }

        foreach (explode('.', $host) as $label) {

            if (! preg_match(
                '/^[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$/D',
                $label
            )) {
                $this->reject();
            }
        }

        $permittedHosts = $allowedHosts
            ?? config('automation.http.allowed_hosts', []);

        if (! in_array(
            $host,
            $permittedHosts,
            true
        )) {
            $this->reject();
        }

        return $host;
    }

    public function resolvePublicIpv4(string $host): string
    {
        $records = @dns_get_record($host, DNS_A);

        if ($records === false) {
            throw new NodeFailedException(
                'Destination DNS resolution failed.'
            );
        }

        $addresses = [];

        foreach ($records as $record) {

            if (($record['type'] ?? null) !== 'A') {
                continue;
            }

            $ip = $record['ip'] ?? '';

            if (! $this->isPublicIpv4($ip)) {
                throw new NodeFailedException(
                    'Destination resolved to a prohibited address.'
                );
            }

            $addresses[] = $ip;
        }

        if ($addresses === []) {
            throw new NodeFailedException(
                'No permitted IPv4 destination was found.'
            );
        }

        return $addresses[0];
    }

    public function isPublicIpv4(string $ip): bool
    {
        if (! filter_var(
            $ip,
            FILTER_VALIDATE_IP,
            FILTER_FLAG_IPV4 | FILTER_FLAG_GLOBAL_RANGE
        )) {
            return false;
        }

        $packed = inet_pton($ip);

        if ($packed === false) {
            return false;
        }

        // Also reject multicast and higher special-use ranges.
        return ord($packed[0]) < 224;
    }

    private function reject(): never
    {
        throw ValidationException::withMessages([
            'definition' => [
                'HTTP destination is not permitted.',
            ],
        ]);
    }
}
