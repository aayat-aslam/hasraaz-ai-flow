<?php

namespace App\Services\Billing\Gateways;

use RuntimeException;
use Throwable;

final class StripeGateway implements BillingGateway
{
    public function __construct(
        private GatewayHttp $http
    ) {}

    private function checkPrice(object $subscription): string
    {
        $priceId = $this->http->id(
            $subscription->price_reference
        );

        $price = $this->http->stripe()
            ->get("/prices/{$priceId}")
            ->throw()
            ->json();

        $this->http->requireMatch(
            ($price['id'] ?? null) === $priceId
            && ($price['active'] ?? false) === true
            && strtoupper($price['currency'] ?? '')
                === $subscription->currency
            && (int) ($price['unit_amount'] ?? 0)
                === (int) $subscription->amount_minor
            && ($price['recurring']['interval'] ?? null)
                === 'month'
            && (int) ($price['recurring']['interval_count'] ?? 0)
                === 1
        );

        return $priceId;
    }

    public function create(object $subscription): array
    {
        try {
            $priceId = $this->checkPrice($subscription);
        } catch (Throwable $exception) {
            // Nothing has been sent that creates something.
            throw CheckoutRejected::from($exception);
        }

        $frontend = rtrim(
            config('billing.frontend_url'),
            '/'
        );

        $session = $this->http->stripe()
            ->withHeaders([
                'Idempotency-Key' => 'hasraaz-checkout-'.$subscription->id,
            ])
            ->post('/checkout/sessions', [
                'mode' => 'subscription',

                'client_reference_id' => $subscription->id,

                'line_items' => [
                    [
                        'price' => $priceId,
                        'quantity' => 1,
                    ],
                ],

                'metadata' => [
                    'billing_id' => $subscription->id,
                ],

                'subscription_data' => [
                    'metadata' => [
                        'billing_id' => $subscription->id,
                    ],
                ],

                'success_url' => $frontend.'/billing?checkout=returned',

                'cancel_url' => $frontend.'/billing?checkout=cancelled',

                'expires_at' => now()->addHour()->timestamp,

                'allow_promotion_codes' => 'false',
            ])
            ->throw(CheckoutRejected::whenRefused(...))
            ->json();

        $url = $this->http->trustedUrl(
            $session['url'] ?? null,
            ['checkout.stripe.com']
        );

        if (! $url) {
            throw new RuntimeException(
                'Missing Stripe checkout URL.'
            );
        }

        return [
            'checkout_reference' => $this->http->id($session['id']),

            'subscription_reference' => null,

            'url' => $url,
        ];
    }

    public function inspect(object $subscription): array
    {
        $remoteId = $subscription->subscription_reference;

        if (! $remoteId) {
            $checkoutId = $this->http->id(
                $subscription->checkout_reference
            );

            $session = $this->http->stripe()
                ->get("/checkout/sessions/{$checkoutId}")
                ->throw()
                ->json();

            $this->http->requireMatch(
                ($session['client_reference_id'] ?? null)
                    === $subscription->id
                && ($session['metadata']['billing_id'] ?? null)
                    === $subscription->id
                && ($session['mode'] ?? null) === 'subscription'
            );

            $remoteId = $session['subscription'] ?? null;

            if (! $remoteId) {
                $providerStatus = $session['status'] ?? 'unknown';

                return [
                    'status' => $providerStatus === 'expired'
                        ? 'ended'
                        : 'pending',

                    'provider_status' => $providerStatus,

                    'subscription_reference' => null,

                    'paid_until' => null,
                    'invoices' => [],
                    'checkout_url' => $this->http->trustedUrl(
                        $session['url'] ?? null,
                        ['checkout.stripe.com']
                    ),
                ];
            }
        }

        $remoteId = $this->http->id($remoteId);

        $remote = $this->http->stripe()
            ->get("/subscriptions/{$remoteId}")
            ->throw()
            ->json();

        $items = $remote['items']['data'] ?? [];

        $item = $items[0] ?? [];

        $this->http->requireMatch(
            ($remote['id'] ?? null) === $remoteId
            && ($remote['metadata']['billing_id'] ?? null)
                === $subscription->id
            && count($items) === 1
            && ($item['price']['id'] ?? null)
                === $subscription->price_reference
            && (int) ($item['quantity'] ?? 0) === 1
            && strtoupper($item['price']['currency'] ?? '')
                === $subscription->currency
            && (int) ($item['price']['unit_amount'] ?? 0)
                === (int) $subscription->amount_minor
        );

        $providerStatus = $remote['status'] ?? 'unknown';

        $periodStart = (int) (
            $item['current_period_start'] ?? 0
        );

        $periodEnd = (int) (
            $item['current_period_end'] ?? 0
        );

        $response = $this->http->stripe()
            ->get('/invoices', [
                'subscription' => $remoteId,
                'limit' => 10,
            ])
            ->throw()
            ->json();

        $invoices = [];
        $paidUntil = null;

        foreach ($response['data'] ?? [] as $invoice) {
            $invoiceSubscription = data_get(
                $invoice,
                'parent.subscription_details.subscription'
            );

            if ($invoiceSubscription !== $remoteId) {
                continue;
            }

            $matchingLine = null;

            foreach (
                $invoice['lines']['data'] ?? [] as $line
            ) {
                if (
                    data_get(
                        $line,
                        'pricing.price_details.price'
                    ) === $subscription->price_reference
                ) {
                    $matchingLine = $line;
                    break;
                }
            }

            $start = (int) data_get(
                $matchingLine,
                'period.start',
                0
            );

            $end = (int) data_get(
                $matchingLine,
                'period.end',
                0
            );

            $amountPaid = (int) (
                $invoice['amount_paid'] ?? 0
            );

            $currency = strtoupper(
                $invoice['currency'] ?? ''
            );

            $invoices[] = [
                'external_id' => $this->http->id(
                    $invoice['id']
                ),

                'number' => $invoice['number'] ?? null,
                'status' => $invoice['status'] ?? 'unknown',

                'currency' => $currency,

                'amount_paid_minor' => $amountPaid,

                'period_start' => $start ?: null,

                'period_end' => $end ?: null,

                'hosted_url' => $this->http->trustedUrl(
                    $invoice['hosted_invoice_url'] ?? null,
                    ['invoice.stripe.com', 'pay.stripe.com']
                ),
            ];

            if (
                ($invoice['status'] ?? null) === 'paid'
                && $amountPaid >= (int) $subscription->amount_minor
                && $currency === $subscription->currency
                && $start === $periodStart
                && $end === $periodEnd
                && $start <= now()->timestamp
                && $end > now()->timestamp
            ) {
                $paidUntil = $end;
            }
        }

        $status = match (true) {
            in_array(
                $providerStatus,
                ['canceled', 'incomplete_expired'],
                true
            ) => 'ended',

            $providerStatus === 'active' && $paidUntil !== null => 'active',

            in_array(
                $providerStatus,
                ['incomplete', 'trialing'],
                true
            ) => 'pending',

            default => 'past_due',
        };

        return [
            'status' => $status,

            'provider_status' => $providerStatus,

            'subscription_reference' => $remoteId,

            'paid_until' => $status === 'active'
                ? $paidUntil
                : null,

            'invoices' => $invoices,
        ];
    }

    public function cancel(object $subscription): void
    {
        $id = $this->http->id(
            $subscription->subscription_reference
        );

        $this->http->stripe()
            ->withHeaders([
                'Idempotency-Key' => 'hasraaz-cancel-'.$subscription->id,
            ])
            ->post("/subscriptions/{$id}", [
                'cancel_at_period_end' => 'true',
            ])
            ->throw();
    }
}
