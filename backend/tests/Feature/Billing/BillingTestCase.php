<?php

namespace Tests\Feature\Billing;

use App\Models\User;
use App\Services\OrganizationService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

abstract class BillingTestCase extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // A new organization needs the owner role.
        $this->seed(RolePermissionSeeder::class);
    }

    protected function organization(): array
    {
        $user = User::factory()->create();

        app(OrganizationService::class)
            ->createForUser($user, 'Billing Test Organization');

        $org = DB::table('organization_members')
            ->where('user_id', $user->id)
            ->value('organization_id');

        $this->assertNotEmpty($org);

        return [$user, (string) $org];
    }
}
