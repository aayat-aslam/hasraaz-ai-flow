<?php

namespace App\Services\Billing\Gateways;

interface BillingGateway
{
    /**
     * Creates one provider-hosted checkout. Throws CheckoutRejected when the
     * provider surely created nothing.
     *
     * @return array{
     *   checkout_reference: ?string,
     *   subscription_reference: ?string,
     *   url: string
     * }
     */
    public function create(object $subscription): array;

    /**
     * Fetches authoritative subscription and invoice data.
     *
     * @return array{
     *   status: string,
     *   provider_status: string,
     *   subscription_reference: ?string,
     *   paid_until: ?int,
     *   invoices: array,
     *   checkout_url?: ?string
     * }
     */
    public function inspect(object $subscription): array;

    public function cancel(object $subscription): void;
}
