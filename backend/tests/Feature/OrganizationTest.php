<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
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

    private function create(User $user, string $name = 'Second Company'): TestResponse
    {
        return $this->actingAs($user, 'api')
            ->postJson('/api/v1/organizations', ['name' => $name]);
    }

    private function entitlement(User $user, string $organizationId): ?string
    {
        return $this->actingAs($user, 'api')
            ->withHeader('X-Organization-Id', $organizationId)
            ->getJson('/api/v1/billing')
            ->json('data.entitlement_status');
    }

    public function test_user_can_create_an_organization(): void
    {
        $user = User::factory()->create();

        $id = $this->create($user, 'My Company')
            ->assertCreated()
            ->assertJsonPath('data.name', 'My Company')
            ->json('data.id');

        $this->assertSame($id, $user->fresh()->current_organization_id);
        $this->assertDatabaseHas('organization_members', [
            'organization_id' => $id,
            'user_id' => $user->id,
            'role_id' => Role::where('slug', 'owner')->value('id'),
            'status' => 'active',
        ]);
        $this->assertSame('trialing', $this->entitlement($user, $id));
    }

    public function test_only_the_first_own_organization_gets_a_trial(): void
    {
        $user = User::factory()->create();

        $first = $this->create($user)->json('data.id');
        $second = $this->create($user)->assertCreated()->json('data.id');

        $this->assertSame('trialing', $this->entitlement($user, $first));
        $this->assertSame('restricted', $this->entitlement($user, $second));

        // Not even when the first trial is over.
        $this->travel(15)->days();
        $third = $this->create($user)->assertCreated()->json('data.id');
        $this->assertSame('restricted', $this->entitlement($user, $third));
    }

    public function test_being_a_member_elsewhere_does_not_use_up_the_trial(): void
    {
        $owner = User::factory()->create();
        $user = User::factory()->create();
        $company = $this->create($owner)->json('data.id');

        OrganizationMember::create([
            'organization_id' => $company,
            'user_id' => $user->id,
            'role_id' => Role::where('slug', 'member')->value('id'),
            'status' => 'active',
            'joined_at' => now(),
        ]);

        $own = $this->create($user)->json('data.id');

        $this->assertSame('trialing', $this->entitlement($user, $own));
    }

    public function test_an_organization_needs_a_name_that_fits(): void
    {
        $user = User::factory()->create();

        foreach (['', '   ', str_repeat('a', 256)] as $name) {
            $this->create($user, $name)->assertJsonValidationErrorFor('name');
        }

        $this->create($user, str_repeat('a', 255))->assertCreated();
        $this->assertDatabaseCount('organizations', 1);
    }

    public function test_creating_organizations_needs_a_login_and_has_a_limit(): void
    {
        $this->postJson('/api/v1/organizations', ['name' => 'Company'])
            ->assertUnauthorized();

        $user = User::factory()->create();

        foreach (range(1, 10) as $_) {
            $this->create($user, '')->assertUnprocessable();
        }

        $this->create($user)->assertTooManyRequests();
    }

    public function test_the_list_shows_only_active_memberships(): void
    {
        $user = User::factory()->create();
        $id = $this->create($user)->json('data.id');
        $left = $this->createOrganizationFor(User::factory()->create());

        OrganizationMember::create([
            'organization_id' => $left->id,
            'user_id' => $user->id,
            'role_id' => Role::where('slug', 'member')->value('id'),
            'status' => 'restricted',
            'joined_at' => now(),
        ]);

        $this->actingAs($user, 'api')
            ->getJson('/api/v1/organizations')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $id)
            ->assertJsonPath('data.0.role', 'owner');
    }
}
