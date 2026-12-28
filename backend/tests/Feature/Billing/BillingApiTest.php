<?php

namespace Tests\Feature\Billing;

class BillingApiTest extends BillingTestCase
{
    public function test_unauthenticated_billing_is_denied(): void
    {
        $this->getJson('/api/v1/billing')
            ->assertUnauthorized();
    }

    public function test_owner_can_view_billing(): void
    {
        [$user, $org] = $this->organization();

        $this->actingAs($user, 'api')
            ->withHeader('X-Organization-Id', $org)
            ->getJson('/api/v1/billing')
            ->assertOk()
            ->assertJsonPath(
                'data.entitlement.status',
                'trialing'
            );
    }

    public function test_foreign_organization_access_is_denied(): void
    {
        [$user] = $this->organization();

        [, $foreign] = $this->organization();

        $response = $this->actingAs($user, 'api')
            ->withHeader('X-Organization-Id', $foreign)
            ->getJson('/api/v1/billing');

        $this->assertContains(
            $response->status(),
            [403, 404]
        );
    }

    public function test_plans_do_not_expose_secret_keys(): void
    {
        [$user, $org] = $this->organization();

        config([
            'billing.stripe.secret' => 'sk_test_private_value',
        ]);

        $response = $this->actingAs($user, 'api')
            ->withHeader('X-Organization-Id', $org)
            ->getJson('/api/v1/billing/plans')
            ->assertOk();

        $this->assertStringNotContainsString(
            'sk_test_private_value',
            $response->getContent()
        );
    }

    public function test_checkout_requires_idempotency_key(): void
    {
        [$user, $org] = $this->organization();

        $this->actingAs($user, 'api')
            ->withHeader('X-Organization-Id', $org)
            ->postJson('/api/v1/billing/checkout', [
                'plan' => 'starter',
                'provider' => 'stripe',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(
                'idempotency_key'
            );
    }
}
