<?php

namespace App\Services\Billing\Gateways;

use App\Contracts\Billing\BillingGateway;
use App\Services\Billing\BillingUrls;
use App\Services\Billing\CheckoutRejected;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

class StripeBillingGateway implements BillingGateway
{
    private function client()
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
            ->asForm()
            ->acceptJson()
            ->connectTimeout(3)
            ->timeout(10)
            ->withOptions(['allow_redirects' => false]);
    }

    private function get(string $path, array $query = []): array
    {
        return $this->client()
            ->get($path, $query)
            ->throw()
            ->json();
    }

    private function checkMode(array $resource): void
    {
        if (
            (bool) ($resource['livemode'] ?? false)
            !== (bool) config('billing.stripe.live_mode')
        ) {
            throw new RuntimeException(
                'Stripe environment mismatch.'
            );
        }
    }

    private function checkPrice(object $subscription): void
    {
        $price = $this->get(
            '/prices/'.rawurlencode(
                $subscription->provider_price_id
            )
        );

        $this->checkMode($price);

        if (
            empty($price['active'])
            || strtoupper($price['currency'] ?? '')
            !== $subscription->currency
            || (int) ($price['unit_amount'] ?? -1)
            !== (int) $subscription->amount_minor
            || data_get($price, 'recurring.interval') !== 'month'
            || (int) data_get(
                $price,
                'recurring.interval_count'
            ) !== 1
        ) {
            throw new RuntimeException(
                'Stripe price configuration mismatch.'
            );
        }
    }

    public function create(object $subscription): array
    {
        try {
            $this->checkPrice($subscription);
        } catch (Throwable $exception) {
            // Nothing has been sent that creates something.
            throw CheckoutRejected::from($exception);
        }

        $frontend = rtrim(
            config('billing.frontend_url'),
            '/'
        );

        $session = $this->client()
            ->withHeaders([
                'Idempotency-Key' => 'hasraaz-checkout-'.$subscription->id,
            ])
            ->post('/checkout/sessions', [
                'mode' => 'subscription',

                'line_items' => [
                    [
                        'price' => $subscription->provider_price_id,
                        'quantity' => 1,
                    ],
                ],

                'client_reference_id' => $subscription->id,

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
            ])
            ->throw(CheckoutRejected::whenRefused(...))
            ->json();

        $this->checkMode($session);

        return [
            'checkout_ref' => $session['id'],
            'subscription_ref' => null,
            'checkout_url' => BillingUrls::safe(
                $session['url'] ?? null,
                'stripe'
            ),
        ];
    }

    public function inspect(object $local): array
    {
        $subscriptionId = $local->subscription_ref;

        if (! $subscriptionId) {
            $session = $this->get(
                '/checkout/sessions/'.rawurlencode(
                    $local->checkout_ref
                )
            );

            $this->checkMode($session);

            if (
                ($session['client_reference_id'] ?? null)
                !== $local->id
                || data_get($session, 'metadata.billing_id')
                !== $local->id
                || ($session['mode'] ?? null)
                !== 'subscription'
            ) {
                throw new RuntimeException(
                    'Checkout ownership mismatch.'
                );
            }

            $subscriptionId = $session['subscription'] ?? null;

            if (! $subscriptionId) {
                return [
                    'subscription_ref' => null,
                    'provider_status' => $session['status'],
                    'status' => $session['status'] === 'expired'
                            ? 'ended'
                            : 'pending',

                    'paid_until' => null,
                    'invoices' => [],
                    'checkout_url' => BillingUrls::safe(
                        $session['url'] ?? null,
                        'stripe'
                    ),
                ];
            }
        }

        $subscription = $this->get(
            '/subscriptions/'.rawurlencode($subscriptionId)
        );

        $this->checkMode($subscription);

        $items = data_get($subscription, 'items.data', []);
        $item = $items[0] ?? [];

        if (
            data_get($subscription, 'metadata.billing_id')
            !== $local->id
            || count($items) !== 1
            || ! empty(data_get($subscription, 'items.has_more'))
            || data_get($item, 'price.id')
            !== $local->provider_price_id
            || strtoupper(data_get($item, 'price.currency', ''))
            !== $local->currency
            || (int) data_get($item, 'price.unit_amount', -1)
            !== (int) $local->amount_minor
            || (int) ($item['quantity'] ?? 0) !== 1
        ) {
            throw new RuntimeException(
                'Unexpected Stripe subscription configuration.'
            );
        }

        $currentStart = (int) (
            $item['current_period_start'] ?? 0
        );

        $currentEnd = (int) (
            $item['current_period_end'] ?? 0
        );

        $result = $this->get('/invoices', [
            'subscription' => $subscriptionId,
            'limit' => 20,
        ]);

        $invoices = [];
        $paidUntil = null;

        foreach ($result['data'] ?? [] as $invoice) {
            $this->checkMode($invoice);

            if (
                data_get(
                    $invoice,
                    'parent.subscription_details.subscription'
                ) !== $subscriptionId
            ) {
                continue;
            }

            $start = null;
            $end = null;
            $matchedLines = 0;

            foreach (
                data_get($invoice, 'lines.data', []) as $line
            ) {
                if (
                    data_get(
                        $line,
                        'pricing.price_details.price'
                    ) === $local->provider_price_id
                    && (int) ($line['quantity'] ?? 0) === 1
                    && data_get(
                        $line,
                        'parent.type'
                    ) === 'subscription_item_details'
                    && ! data_get(
                        $line,
                        'parent.subscription_item_details.proration',
                        false
                    )
                ) {
                    $matchedLines++;
                    $start = (int) data_get(
                        $line,
                        'period.start'
                    );
                    $end = (int) data_get(
                        $line,
                        'period.end'
                    );
                }
            }

            $currency = strtoupper(
                $invoice['currency'] ?? ''
            );

            $amount = (int) ($invoice['amount_paid'] ?? 0);

            if (
                ($invoice['status'] ?? null) === 'paid'
                && $currency === $local->currency
                && $amount >= $local->amount_minor
                && $matchedLines === 1
                && ! data_get($invoice, 'lines.has_more')
                && $start === $currentStart
                && $end === $currentEnd
                && $start <= time()
                && $end > time()
            ) {
                $paidUntil = $end;
            }

            $invoices[] = [
                'external_id' => $invoice['id'],
                'number' => $invoice['number'] ?? null,
                'status' => $invoice['status'],
                'currency' => $currency,
                'amount_paid_minor' => max(0, $amount),
                'period_start' => $start,
                'period_end' => $end,
                'hosted_url' => BillingUrls::safe(
                    $invoice['hosted_invoice_url'] ?? null,
                    'stripe'
                ),
            ];
        }

        $state = $subscription['status'];

        $terminal = in_array(
            $state,
            ['canceled', 'incomplete_expired'],
            true
        );

        $active = $state === 'active' && $paidUntil !== null;

        return [
            'subscription_ref' => $subscriptionId,
            'provider_status' => $state,

            'status' => $terminal
                ? 'ended'
                : (
                    $active
                        ? 'active'
                        : (
                            $state === 'incomplete'
                                ? 'pending'
                                : 'past_due'
                        )
                ),

            'paid_until' => $active ? $paidUntil : null,
            'invoices' => $invoices,
            'checkout_url' => null,
        ];
    }

    public function cancel(object $subscription): void
    {
        if (! $subscription->subscription_ref) {
            throw new RuntimeException(
                'Missing Stripe subscription ID.'
            );
        }

        $result = $this->client()
            ->withHeaders([
                'Idempotency-Key' => 'hasraaz-cancel-'.$subscription->id,
            ])
            ->post(
                '/subscriptions/'.rawurlencode(
                    $subscription->subscription_ref
                ),
                [
                    'cancel_at_period_end' => 'true',
                ]
            )
            ->throw()
            ->json();

        if (empty($result['cancel_at_period_end'])) {
            throw new RuntimeException(
                'Stripe cancellation was not confirmed.'
            );
        }
    }
}
