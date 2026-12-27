<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\AiCredential;
use App\Services\OrganizationService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AiCredentialTest extends TestCase
{
    use RefreshDatabase;

    public function test_credential_is_encrypted_and_hidden(): void
    {
        $this->seed(RolePermissionSeeder::class);

        $user = User::factory()->create();

        $organization = app(OrganizationService::class)
            ->createForUser(
                $user,
                'AI Test Organization'
            );

        $this->actingAs($user, 'api');

        $this->withHeader(
            'X-Organization-Id',
            $organization->id
        );

        $key = 'fake-api-key-for-testing';

        $response = $this->postJson(
            '/api/v1/ai/credentials',
            [
                'provider' => 'openai',
                'name' => 'Test OpenAI',
                'api_key' => $key,
            ]
        )->assertCreated();

        $id = $response->json('data.id');

        $this->assertStringNotContainsString(
            $key,
            $response->getContent()
        );

        $rawValue = DB::table('ai_credentials')
            ->where('id', $id)
            ->value('api_key');

        $this->assertNotSame($key, $rawValue);

        $this->assertSame(
            $key,
            AiCredential::findOrFail($id)->api_key
        );

        $list = $this->getJson(
            '/api/v1/ai/credentials'
        )->assertOk();

        $this->assertStringNotContainsString(
            $key,
            $list->getContent()
        );
    }

    public function test_other_tenant_cannot_rotate_credentials(): void
    {
        $this->seed(RolePermissionSeeder::class);

        $userA = User::factory()->create();

        $organizationA =
            app(OrganizationService::class)
                ->createForUser($userA, 'Company A');

        $credential = AiCredential::create([
            'organization_id' => $organizationA->id,
            'created_by' => $userA->id,
            'provider' => 'openai',
            'name' => 'Private Connection',
            'api_key' => 'original-test-secret',
            'enabled' => true,
        ]);

        $userB = User::factory()->create();

        $organizationB =
            app(OrganizationService::class)
                ->createForUser($userB, 'Company B');

        $this->actingAs($userB, 'api');

        $this->withHeader(
            'X-Organization-Id',
            $organizationB->id
        );

        $this->putJson(
            "/api/v1/ai/credentials/{$credential->id}/rotate",
            [
                'api_key' => 'another-test-secret',
            ]
        )->assertNotFound();

        $this->assertSame(
            'original-test-secret',
            $credential->fresh()->api_key
        );
    }
}
