<?php

namespace Tests\Unit\Automation;

use App\Services\Automation\Triggers\WebhookSignature;
use Illuminate\Support\Str;
use Tests\TestCase;

class WebhookSignatureTest extends TestCase
{
    public function test_valid_signature_is_accepted(): void
    {
        $secret = 'test-secret';

        $timestamp = (string) now()->timestamp;

        $eventId = (string) Str::uuid();

        $body = '{"event":"customer.created"}';

        $signature = hash_hmac(

            'sha256',

            "{$timestamp}.{$eventId}.{$body}",

            $secret
        );

        $this->assertTrue(

            (new WebhookSignature())->verify(

                $secret,

                $timestamp,

                $eventId,

                $signature,

                $body
            )
        );
    }

    public function test_modified_body_is_rejected(): void
    {
        $secret = 'test-secret';

        $timestamp = (string) now()->timestamp;

        $eventId = (string) Str::uuid();

        $body = '{"amount":100}';

        $signature = hash_hmac(

            'sha256',

            "{$timestamp}.{$eventId}.{$body}",

            $secret
        );

        $this->assertFalse(

            (new WebhookSignature())->verify(

                $secret,

                $timestamp,

                $eventId,

                $signature,

                '{"amount":500}'
            )
        );
    }

    public function test_expired_signature_is_rejected(): void
    {
        $secret = 'test-secret';

        $timestamp = (string) now()
            ->subMinutes(10)
            ->timestamp;

        $eventId = (string) Str::uuid();

        $body = '{}';

        $signature = hash_hmac(

            'sha256',

            "{$timestamp}.{$eventId}.{$body}",

            $secret
        );

        $this->assertFalse(

            (new WebhookSignature())->verify(

                $secret,

                $timestamp,

                $eventId,

                $signature,

                $body
            )
        );
    }
}
