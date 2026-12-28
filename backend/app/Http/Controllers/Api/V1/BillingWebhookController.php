<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Stripe\Webhook;
use Throwable;

class BillingWebhookController extends Controller
{
    public function stripe(Request $request)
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
        } catch (Throwable) {
            abort(400, 'Invalid webhook signature.');
        }

        abort_unless(
            (bool) ($event['livemode'] ?? false)
            === (bool) config('billing.stripe.live_mode'),
            400,
            'Invalid payment environment.'
        );

        $type = $event['type'];
        $object = data_get($event, 'data.object', []);

        $ref = null;
        $column = null;

        if (str_starts_with($type, 'checkout.session.')) {
            $ref = $object['id'] ?? null;
            $column = 'checkout_ref';
        } elseif (
            str_starts_with($type, 'customer.subscription.')
        ) {
            $ref = $object['id'] ?? null;
            $column = 'subscription_ref';
        } elseif (str_starts_with($type, 'invoice.')) {
            $ref = data_get(
                $object,
                'parent.subscription_details.subscription'
            ) ?? ($object['subscription'] ?? null);

            $column = 'subscription_ref';
        }

        return $this->persist(
            'stripe',
            $event['id'],
            $type,
            $column,
            $ref
        );
    }

    public function razorpay(Request $request)
    {
        $raw = $request->getContent();

        abort_if(strlen($raw) > 1048576, 413);

        $secret = config(
            'billing.razorpay.webhook_secret'
        );

        abort_unless($secret, 503);

        $expected = hash_hmac('sha256', $raw, $secret);

        abort_unless(
            hash_equals(
                $expected,
                (string) $request->header(
                    'X-Razorpay-Signature'
                )
            ),
            400,
            'Invalid webhook signature.'
        );

        try {
            $event = json_decode(
                $raw,
                true,
                512,
                JSON_THROW_ON_ERROR
            );
        } catch (Throwable) {
            abort(400, 'Invalid webhook body.');
        }

        abort_unless(
            is_array($event)
            && is_string($event['event'] ?? null),
            400
        );

        $ref = data_get(
            $event,
            'payload.subscription.entity.id'
        );

        return $this->persist(
            'razorpay',
            (string) $request->header('X-Razorpay-Event-Id'),
            $event['event'],
            'subscription_ref',
            $ref
        );
    }

    private function persist(
        string $provider,
        string $eventId,
        string $type,
        ?string $column,
        mixed $ref
    ) {
        abort_if(
            $eventId === ''
            || strlen($eventId) > 255
            || strlen($type) > 255,
            400
        );

        $ref = is_string($ref) && strlen($ref) <= 255
            ? $ref
            : null;

        DB::transaction(function () use (
            $provider,
            $eventId,
            $type,
            $column,
            $ref
        ) {
            $inserted = DB::table(
                'billing_webhook_events'
            )->insertOrIgnore([
                'provider' => $provider,
                'event_id' => $eventId,
                'event_type' => $type,
                'resource_ref' => $ref,
                'received_at' => now(),
            ]);

            if (!$inserted) {
                return;
            }

            if ($ref && $column) {
                DB::table('billing_subscriptions')
                    ->where('provider', $provider)
                    ->where($column, $ref)
                    ->where('is_open', true)
                    ->update([
                        'next_sync_at' => now(),
                        'sync_version' => DB::raw(
                            'sync_version + 1'
                        ),
                        'updated_at' => now(),
                    ]);
            }
        });

        return response()->json([
            'received' => true,
        ]);
    }
}
