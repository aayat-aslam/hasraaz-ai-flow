<?php

namespace App\Services\Billing\Gateways;

use RuntimeException;
use Throwable;

final class RazorpayGateway implements BillingGateway
{
    private const HOSTS = [
        'rzp.io',
        'rzp.in',
        'pay.razorpay.com',
    ];

    public function __construct(
        private GatewayHttp $http
    ) {}

    private function checkPlan(object $subscription): string
    {
        $planId = $this->http->id(
            $subscription->price_reference
        );

        $plan = $this->http->razorpay()
            ->get("/plans/{$planId}")
            ->throw()
            ->json();

        $this->http->requireMatch(
            ($plan['id'] ?? null) === $planId
            && ($plan['period'] ?? null) === 'monthly'
            && (int) ($plan['interval'] ?? 0) === 1
            && strtoupper($plan['item']['currency'] ?? '')
                === $subscription->currency
            && (int) ($plan['item']['amount'] ?? 0)
                === (int) $subscription->amount_minor
        );

        return $planId;
    }

    public function create(object $subscription): array
    {
        try {
            $planId = $this->checkPlan($subscription);
        } catch (Throwable $exception) {
            // Nothing has been sent that creates something.
            throw CheckoutRejected::from($exception);
        }

        $remote = $this->http->razorpay()
            ->post('/subscriptions', [
                'plan_id' => $planId,

                'quantity' => 1,

                'total_count' => config(
                    'billing.razorpay.total_count'
                ),

                'customer_notify' => false,

                'expire_by' => now()
                    ->addDay()
                    ->timestamp,

                'notes' => [
                    'billing_id' => $subscription->id,
                ],
            ])
            ->throw(CheckoutRejected::whenRefused(...))
            ->json();

        $url = $this->http->trustedUrl(
            $remote['short_url'] ?? null,
            self::HOSTS
        );

        if (! $url) {
            throw new RuntimeException(
                'Missing Razorpay authorization URL.'
            );
        }

        return [
            'checkout_reference' => null,

            'subscription_reference' => $this->http->id($remote['id']),

            'url' => $url,
        ];
    }

    public function inspect(object $subscription): array
    {
        $remoteId = $this->http->id(
            $subscription->subscription_reference
        );

        $remote = $this->http->razorpay()
            ->get("/subscriptions/{$remoteId}")
            ->throw()
            ->json();

        $this->http->requireMatch(
            ($remote['id'] ?? null) === $remoteId
            && data_get($remote, 'notes.billing_id')
                === $subscription->id
            && ($remote['plan_id'] ?? null)
                === $subscription->price_reference
            && (int) ($remote['quantity'] ?? 0) === 1
        );

        $providerStatus = $remote['status'] ?? 'unknown';

        $periodStart = (int) ($remote['current_start'] ?? 0);
        $periodEnd = (int) ($remote['current_end'] ?? 0);

        $invoices = [];
        $paidUntil = null;

        $waiting = in_array(
            $providerStatus,
            ['created', 'authenticated'],
            true
        );

        // Before the first payment there is only a draft. Saving it would give
        // every abandoned checkout an invoice number.
        $response = $waiting ? [] : $this->http->razorpay()
            ->get('/invoices', [
                'subscription_id' => $remoteId,
                'count' => 10,
            ])
            ->throw()
            ->json();

        foreach ($response['items'] ?? [] as $invoice) {
            $amountPaid = (int) (
                $invoice['amount_paid'] ?? 0
            );

            $currency = strtoupper(
                $invoice['currency'] ?? ''
            );

            $start = (int) (
                $invoice['billing_start'] ?? 0
            );

            $end = (int) (
                $invoice['billing_end'] ?? 0
            );

            $invoiceId = $this->http->id(
                $invoice['id']
            );

            $invoices[] = [
                'external_id' => $invoiceId,
                'number' => $invoice['invoice_number'] ?? null,

                'status' => $invoice['status'] ?? 'unknown',

                'currency' => $currency,

                'amount_paid_minor' => $amountPaid,

                'period_start' => $start ?: null,

                'period_end' => $end ?: null,

                'hosted_url' => $this->http->trustedUrl(
                    $invoice['short_url'] ?? null,
                    self::HOSTS
                ),
            ];

            // Once is enough, but every invoice has to be listed.
            if (
                $paidUntil !== null
                || ($invoice['status'] ?? null) !== 'paid'
                || $amountPaid < (int) $subscription->amount_minor
                || $currency !== $subscription->currency
                || $start !== $periodStart
                || $end !== $periodEnd
                || $start > now()->timestamp
                || $end <= now()->timestamp
                || empty($invoice['payment_id'])
            ) {
                continue;
            }

            $paymentId = $this->http->id(
                $invoice['payment_id']
            );

            $payment = $this->http->razorpay()
                ->get("/payments/{$paymentId}")
                ->throw()
                ->json();

            if (
                ($payment['status'] ?? null) === 'captured'
                && ($payment['invoice_id'] ?? null) === $invoiceId
                && strtoupper($payment['currency'] ?? '')
                    === $subscription->currency
                && (
                    (int) ($payment['amount'] ?? 0)
                    - (int) ($payment['amount_refunded'] ?? 0)
                ) >= (int) $subscription->amount_minor
            ) {
                $paidUntil = $end;
            }
        }

        $status = match (true) {
            in_array(
                $providerStatus,
                ['cancelled', 'completed', 'expired'],
                true
            ) => 'ended',

            $providerStatus === 'active'
                && $paidUntil !== null => 'active',

            $waiting => 'pending',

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
            'checkout_url' => $status === 'pending'
                ? $this->http->trustedUrl(
                    $remote['short_url'] ?? null,
                    self::HOSTS
                )
                : null,
        ];
    }

    public function cancel(object $subscription): void
    {
        $id = $this->http->id(
            $subscription->subscription_reference
        );

        $this->http->razorpay()
            ->post("/subscriptions/{$id}/cancel", [
                'cancel_at_cycle_end' => true,
            ])
            ->throw();
    }
}
