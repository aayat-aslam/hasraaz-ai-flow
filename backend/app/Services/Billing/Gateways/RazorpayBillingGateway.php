<?php

namespace App\Services\Billing\Gateways;

use App\Contracts\Billing\BillingGateway;
use App\Services\Billing\BillingUrls;
use App\Services\Billing\CheckoutRejected;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

class RazorpayBillingGateway implements BillingGateway
{
    private function client()
    {
        if (
            ! config('billing.razorpay.key_id')
            || ! config('billing.razorpay.key_secret')
        ) {
            throw new RuntimeException(
                'Razorpay is not configured.'
            );
        }

        return Http::baseUrl('https://api.razorpay.com/v1')
            ->withBasicAuth(
                config('billing.razorpay.key_id'),
                config('billing.razorpay.key_secret')
            )
            ->acceptJson()
            ->asJson()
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

    private function checkPrice(object $subscription): void
    {
        $plan = $this->get(
            '/plans/'.rawurlencode(
                $subscription->provider_price_id
            )
        );

        if (
            ($plan['period'] ?? null) !== 'monthly'
            || (int) ($plan['interval'] ?? 0) !== 1
            || data_get($plan, 'item.currency')
            !== $subscription->currency
            || (int) data_get($plan, 'item.amount', -1)
            !== (int) $subscription->amount_minor
        ) {
            throw new RuntimeException(
                'Razorpay plan configuration mismatch.'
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

        $remote = $this->client()
            ->post('/subscriptions', [
                'plan_id' => $subscription->provider_price_id,

                'total_count' => (int) config(
                    'billing.razorpay.total_count'
                ),

                'quantity' => 1,
                'customer_notify' => false,
                'expire_by' => now()->addHours(24)->timestamp,

                'notes' => [
                    'billing_id' => $subscription->id,
                ],
            ])
            ->throw(CheckoutRejected::whenRefused(...))
            ->json();

        return [
            'checkout_ref' => null,
            'subscription_ref' => $remote['id'],
            'checkout_url' => BillingUrls::safe(
                $remote['short_url'] ?? null,
                'razorpay'
            ),
        ];
    }

    public function inspect(object $local): array
    {
        $subscription = $this->get(
            '/subscriptions/'.rawurlencode(
                $local->subscription_ref
            )
        );

        if (
            ($subscription['id'] ?? null)
            !== $local->subscription_ref
            || data_get($subscription, 'notes.billing_id')
            !== $local->id
            || ($subscription['plan_id'] ?? null)
            !== $local->provider_price_id
            || (int) ($subscription['quantity'] ?? 0) !== 1
        ) {
            throw new RuntimeException(
                'Razorpay subscription ownership mismatch.'
            );
        }

        $state = $subscription['status'];

        if (
            in_array(
                $state,
                ['created', 'authenticated'],
                true
            )
        ) {
            return [
                'subscription_ref' => $subscription['id'],
                'provider_status' => $state,
                'status' => 'pending',
                'paid_until' => null,
                'invoices' => [],
                'checkout_url' => BillingUrls::safe(
                    $subscription['short_url'] ?? null,
                    'razorpay'
                ),
            ];
        }

        $currentStart = (int) (
            $subscription['current_start'] ?? 0
        );

        $currentEnd = (int) (
            $subscription['current_end'] ?? 0
        );

        $result = $this->get('/invoices', [
            'subscription_id' => $subscription['id'],
            'count' => 20,
        ]);

        $invoices = [];
        $paidUntil = null;

        foreach ($result['items'] ?? [] as $invoice) {
            $start = (int) ($invoice['billing_start'] ?? 0);
            $end = (int) ($invoice['billing_end'] ?? 0);

            $currency = $invoice['currency'] ?? '';
            $amount = (int) ($invoice['amount_paid'] ?? 0);

            if (
                ($invoice['status'] ?? null) === 'paid'
                && $currency === $local->currency
                && $amount >= $local->amount_minor
                && $start === $currentStart
                && $end === $currentEnd
                && $start <= time()
                && $end > time()
                && ! empty($invoice['payment_id'])
                && (int) ($subscription['paid_count'] ?? 0) > 0
                && $state === 'active'
                && $paidUntil === null
            ) {
                $payment = $this->get(
                    '/payments/'.rawurlencode(
                        $invoice['payment_id']
                    )
                );

                if (
                    ($payment['status'] ?? null) === 'captured'
                    && ($payment['invoice_id'] ?? null)
                    === $invoice['id']
                    && ($payment['currency'] ?? null)
                    === $local->currency
                    && (int) ($payment['amount'] ?? 0)
                    >= $local->amount_minor
                    && (int) ($payment['amount_refunded'] ?? 0)
                    === 0
                ) {
                    $paidUntil = $end;
                }
            }

            $invoices[] = [
                'external_id' => $invoice['id'],
                'number' => $invoice['invoice_number'] ?? null,
                'status' => $invoice['status'],
                'currency' => $currency,
                'amount_paid_minor' => max(0, $amount),
                'period_start' => $start ?: null,
                'period_end' => $end ?: null,
                'hosted_url' => BillingUrls::safe(
                    $invoice['short_url'] ?? null,
                    'razorpay'
                ),
            ];
        }

        $terminal = in_array(
            $state,
            ['cancelled', 'completed', 'expired'],
            true
        );

        $active = $state === 'active' && $paidUntil !== null;

        return [
            'subscription_ref' => $subscription['id'],
            'provider_status' => $state,

            'status' => $terminal
                ? 'ended'
                : ($active ? 'active' : 'past_due'),

            'paid_until' => $active ? $paidUntil : null,
            'invoices' => $invoices,
            'checkout_url' => null,
        ];
    }

    public function cancel(object $subscription): void
    {
        if (! $subscription->subscription_ref) {
            throw new RuntimeException(
                'Missing Razorpay subscription ID.'
            );
        }

        $this->client()
            ->post(
                '/subscriptions/'.rawurlencode(
                    $subscription->subscription_ref
                ).'/cancel',
                [
                    'cancel_at_cycle_end' => true,
                ]
            )
            ->throw();
    }
}
