<?php

namespace Tests\Feature;

use App\Models\IntegrationConnection;

class IntegrationApiTest extends AutomationTestCase
{
    public function test_unauthenticated_catalog_is_rejected(): void
    {
        $this->getJson(

            '/api/v1/integrations/catalog'

        )->assertUnauthorized();
    }

    public function test_owner_can_access_catalog(): void
    {
        [$user, $organization] =
            $this->publishedWorkflow();

        $this->actingAs($user, 'api');

        $this->getJson(

            '/api/v1/integrations/catalog',

            [
                'X-Organization-Id' => $organization->id,
            ]

        )->assertOk()

            ->assertJsonCount(
                39,
                'data.actions'
            );
    }

    public function test_connection_secrets_are_not_returned(): void
    {
        [$user, $organization] =
            $this->publishedWorkflow();

        IntegrationConnection::create([

            'organization_id' => $organization->id,

            'created_by' => $user->id,

            'provider' => 'gmail',

            'name' => 'Private connection',

            'status' => 'active',

            'settings' => [],

            'scopes' => [],

            'secrets' => [
                'access_token' => 'private-access-token',
            ],
        ]);

        $this->actingAs($user, 'api');

        $response = $this->getJson(

            '/api/v1/integrations/connections',

            [
                'X-Organization-Id' => $organization->id,
            ]

        )->assertOk();

        $this->assertStringNotContainsString(

            'private-access-token',

            $response->getContent()
        );

        $this->assertArrayNotHasKey(

            'secrets',

            $response->json('data.0')
        );
    }

    public function test_other_organization_cannot_disconnect_connection(): void
    {
        [$owner, $organization] =
            $this->publishedWorkflow();

        [$otherUser, $otherOrganization] =
            $this->publishedWorkflow();

        $connection = IntegrationConnection::create([

            'organization_id' => $organization->id,

            'created_by' => $owner->id,

            'provider' => 'gmail',

            'name' => 'Private connection',

            'status' => 'active',

            'settings' => [],

            'scopes' => [],

            'secrets' => [
                'access_token' => 'private-token',
            ],
        ]);

        $this->actingAs($otherUser, 'api');

        $this->deleteJson(

            "/api/v1/integrations/connections/{$connection->id}",

            [],

            [
                'X-Organization-Id' => $otherOrganization->id,
            ]

        )->assertNotFound();

        $this->assertSame(

            'active',

            $connection->fresh()->status
        );
    }
}
