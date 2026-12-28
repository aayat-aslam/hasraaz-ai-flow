<?php

namespace App\Contracts\Billing;

interface BillingGateway
{
    /**
     * Create a hosted subscription checkout.
     *
     * Returns checkout_ref, subscription_ref and checkout_url.
     */
    public function create(object $subscription): array;

    /**
     * Retrieve authoritative subscription and invoice state.
     */
    public function inspect(object $subscription): array;

    /**
     * Request cancellation at the end of the paid billing cycle.
     */
    public function cancel(object $subscription): void;
}
