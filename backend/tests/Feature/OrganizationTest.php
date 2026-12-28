<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrganizationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(
            RolePermissionSeeder::class
        );
    }

    private function createOrganizationFor(User $user): Organization
    {
        $organization = Organization::create([
            'name' => 'Company '.$user->id,
            'slug' => 'company-'.$user->id,
            'owner_id' => $user->id,
            'status' => 'active',
        ]);

        OrganizationMember::create([
            'organization_id' => $organization->id,
            'user_id' => $user->id,
            'role_id' => Role::where('slug', 'owner')->value('id'),
            'status' => 'active',
            'joined_at' => now(),
        ]);

        return $organization;
    }

    public function test_user_can_access_own_organization(): void
    {
        $user = User::factory()->create();

        $organization = $this->createOrganizationFor($user);

        $token = $this->tokenFor($user);

        $response = $this
            ->withHeader('Authorization', 'Bearer '.$token)
            ->withHeader('X-Organization-Id', $organization->id)
            ->getJson('/api/v1/organization');

        $response->assertOk();
    }

    public function test_user_cannot_access_another_organization(): void
    {
        $userA = User::factory()->create();
        $userB = User::factory()->create();

        $organizationB = $this->createOrganizationFor($userB);

        $token = $this->tokenFor($userA);

        $response = $this
            ->withHeader('Authorization', 'Bearer '.$token)
            ->withHeader('X-Organization-Id', $organizationB->id)
            ->getJson('/api/v1/organization');

        $response->assertForbidden();
    }

    public function test_user_can_access_organization_members(): void
    {
        $user = User::factory()->create();

        $organization = $this->createOrganizationFor($user);

        $token = $this->tokenFor($user);

        $response = $this
            ->withHeader('Authorization', 'Bearer '.$token)
            ->withHeader('X-Organization-Id', $organization->id)
            ->getJson('/api/v1/organization/members');

        $response->assertOk();
    }

    public function test_invalid_organization_header_is_rejected(): void
    {
        $user = User::factory()->create();

        $this->withToken($this->tokenFor($user))
            ->withHeader('X-Organization-Id', 'not-a-uuid')
            ->getJson('/api/v1/organization')
            ->assertUnprocessable()
            ->assertJson(['message' => 'Invalid organization ID.']);
    }

    public function test_user_can_switch_organization(): void
    {
        $user = User::factory()->create();

        $organization = $this->createOrganizationFor($user);

        $this->withToken($this->tokenFor($user))
            ->postJson('/api/v1/organizations/switch', [
                'organization_id' => $organization->id,
            ])
            ->assertOk();

        $this->assertSame(
            $organization->id,
            $user->fresh()->current_organization_id
        );
    }

    public function test_user_cannot_switch_to_another_organization(): void
    {
        $user = User::factory()->create();

        $organization = $this->createOrganizationFor(
            User::factory()->create()
        );

        $this->withToken($this->tokenFor($user))
            ->postJson('/api/v1/organizations/switch', [
                'organization_id' => $organization->id,
            ])
            ->assertForbidden();

        $this->assertNull($user->fresh()->current_organization_id);
    }

    public function test_owner_can_add_member(): void
    {
        $owner = User::factory()->create();
        $newMember = User::factory()->create();

        $organization = $this->createOrganizationFor($owner);

        $this->withToken($this->tokenFor($owner))
            ->withHeader('X-Organization-Id', $organization->id)
            ->postJson('/api/v1/organization/members', [
                'email' => $newMember->email,
                'role' => 'member',
            ])
            ->assertCreated();

        $this->assertDatabaseHas('organization_members', [
            'organization_id' => $organization->id,
            'user_id' => $newMember->id,
            'role_id' => Role::where('slug', 'member')->value('id'),
            'status' => 'active',
        ]);
    }
}
