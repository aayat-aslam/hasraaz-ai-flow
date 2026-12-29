<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Stripe\Exception\SignatureVerificationException;
use Stripe\Webhook;
use UnexpectedValueException;

final class BillingWebhookController extends Controller
{
    public function stripe(Request $request): JsonResponse
    {
        $raw = $request->getContent();

        abort_if(strlen($raw) > 1048576, 413);

        $secret = config('billing.stripe.webhook_secret');

        abort_unless($secret, 503);

        try {
            $event = Webhook::constructEvent(
                $raw,
                (string) $request->header('Stripe-Signature'),
                $secret
            )->toArray();
        } catch (
            UnexpectedValueException|
            SignatureVerificationException $exception
        ) {
            abort(400, 'Invalid Stripe webhook.');
        }

        $type = $event['type'] ?? '';

        $object = data_get($event, 'data.object', []);

        $reference = match (true) {
            str_starts_with($type, 'checkout.session.') => $object['id'] ?? null,

            str_starts_with($type, 'customer.subscription.') => $object['id'] ?? null,

            str_starts_with($type, 'invoice.') => data_get(
                $object,
                'parent.subscription_details.subscription'
            ) ?? ($object['subscription'] ?? null),

            default => null,
        };

        return $this->store(
            'stripe',
            (string) ($event['id'] ?? ''),
            $type,
            $reference,
            $raw
        );
    }

    public function razorpay(Request $request): JsonResponse
    {
        $raw = $request->getContent();

        abort_if(strlen($raw) > 1048576, 413);

        $secret = config(
            'billing.razorpay.webhook_secret'
        );

        abort_unless($secret, 503);

        $signature = (string) $request->header(
            'X-Razorpay-Signature'
        );

        $expected = hash_hmac(
            'sha256',
            $raw,
            $secret
        );

        abort_unless(
            hash_equals($expected, $signature),
            400,
            'Invalid Razorpay webhook.'
        );

        try {
            $event = json_decode(
                $raw,
                true,
                512,
                JSON_THROW_ON_ERROR
            );
        } catch (\JsonException $exception) {
            abort(400, 'Invalid JSON.');
        }

        abort_unless(is_array($event), 400);

        $reference = data_get(
            $event,
            'payload.subscription.entity.id'
        );

        return $this->store(
            'razorpay',

            (string) $request->header(
                'X-Razorpay-Event-Id'
            ),

            (string) ($event['event'] ?? ''),

            $reference,

            $raw
        );
    }

    private function store(
        string $provider,
        string $eventId,
        string $eventType,
        mixed $reference,
        string $raw
    ): JsonResponse {
        abort_unless(
            $eventId !== ''
            && strlen($eventId) <= 200
            && $eventType !== ''
            && strlen($eventType) <= 150,
            400,
            'Invalid webhook event metadata.'
        );

        if ($reference !== null) {
            abort_unless(
                is_string($reference)
                && preg_match(
                    '/^[a-zA-Z0-9_]{1,200}$/',
                    $reference
                ),
                400
            );
        }

        DB::transaction(function () use (
            $provider,
            $eventId,
            $eventType,
            $reference,
            $raw
        ) {
            $inserted = DB::table(
                'billing_webhook_events'
            )->insertOrIgnore([
                'provider' => $provider,

                'event_id' => $eventId,

                'event_type' => $eventType,

                'remote_reference' => $reference,

                'payload_hash' => hash('sha256', $raw),

                'received_at' => now(),
            ]);

            if (! $inserted || ! $reference) {
                return;
            }

            DB::table('billing_subscriptions')
                ->where('provider', $provider)
                ->where('is_open', true)
                ->where(function ($query) use ($reference) {
                    $query->where(
                        'subscription_reference',
                        $reference
                    )->orWhere(
                        'checkout_reference',
                        $reference
                    );
                })
                ->update([
                    'sync_version' => DB::raw(
                        'sync_version + 1'
                    ),

                    'next_sync_at' => now(),

                    'updated_at' => now(),
                ]);
        });

        return response()->json([
            'received' => true,
        ]);
    }
}
