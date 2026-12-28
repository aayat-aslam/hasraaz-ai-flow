<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PermissionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(
            RolePermissionSeeder::class
        );
    }

    public function test_viewer_cannot_add_members(): void
    {
        $user = User::factory()->create();

        $organization = Organization::create([
            'name' => 'Viewer Company',
            'slug' => 'viewer-company',
            'owner_id' => $user->id,
            'status' => 'active',
        ]);

        OrganizationMember::create([
            'organization_id' => $organization->id,
            'user_id' => $user->id,
            'role_id' => Role::where('slug', 'viewer')->value('id'),
            'status' => 'active',
            'joined_at' => now(),
        ]);

        $token = $this->tokenFor($user);

        $this->withHeader(
            'Authorization',
            'Bearer '.$token
        )
            ->withHeader(
                'X-Organization-Id',
                $organization->id
            )
            ->postJson('/api/v1/organization/members', [
                'email' => 'another@example.com',
                'role' => 'member',
            ])
            ->assertForbidden()
            ->assertJson([
                'message' => 'You do not have permission to perform this action.',
            ]);
    }
}
