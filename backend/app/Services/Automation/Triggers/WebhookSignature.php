<?php

namespace App\Services\Automation\Triggers;

use Illuminate\Support\Str;

class WebhookSignature
{
    public function verify(
        string $secret,
        string $timestamp,
        string $eventId,
        string $signature,
        string $rawBody
    ): bool {
        if (!preg_match('/^\d{10}$/D', $timestamp)) {
            return false;
        }

        if (!Str::isUuid($eventId)) {
            return false;
        }

        if (!preg_match('/^[a-f0-9]{64}$/D', $signature)) {
            return false;
        }

        $tolerance = config(
            'automation.webhook_signature_tolerance',
            300
        );

        if (abs(now()->timestamp - (int) $timestamp) > $tolerance) {
            return false;
        }

        $expected = hash_hmac(
            'sha256',
            $timestamp . '.' . $eventId . '.' . $rawBody,
            $secret
        );

        return hash_equals(
            $expected,
            $signature
        );
    }
}
