<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use App\Services\Billing\BillingAccounts;
use App\Services\Billing\BillingEntitlements;
use App\Services\OrganizationService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class BillingTrialTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->freezeSecond();
        $this->seed(RolePermissionSeeder::class);
    }

    private function lock(Organization $organization): object
    {
        return DB::transaction(
            fn () => app(BillingAccounts::class)->lock($organization->id)
        );
    }

    private function entitlement(Organization $organization): string
    {
        return app(BillingEntitlements::class)
            ->resolve($this->lock($organization), null)['status'];
    }

    public function test_a_new_organization_gets_one_trial(): void
    {
        $organization = app(OrganizationService::class)
            ->createForUser(User::factory()->create(), 'Company');

        $account = DB::table('organization_billing')->sole();

        $this->assertSame($organization->id, $account->organization_id);
        $this->assertTrue(
            Carbon::parse($account->trial_ends_at)->equalTo(now()->addDays(14))
        );
        $this->assertSame('trialing', $this->entitlement($organization));

        $this->travel(14)->days();

        // Asking again must not start another one.
        $this->assertSame('restricted', $this->entitlement($organization));
        $this->assertSame(1, DB::table('organization_billing')->count());
    }

    public function test_an_organization_created_elsewhere_gets_its_trial_later(): void
    {
        $organization = Organization::create([
            'name' => 'Company',
            'slug' => 'company',
            'owner_id' => User::factory()->create()->id,
            'status' => 'active',
        ]);

        $this->assertSame(0, DB::table('organization_billing')->count());

        $this->travel(3)->days();

        // Counted from the day the organization was created.
        $this->assertTrue(
            Carbon::parse($this->lock($organization)->trial_ends_at)
                ->equalTo(now()->addDays(11))
        );
    }

    public function test_no_trial_is_left_when_creating_the_organization_fails(): void
    {
        DB::table('permission_role')->delete();
        DB::table('roles')->delete();
        $user = User::factory()->create();

        try {
            app(OrganizationService::class)->createForUser($user, 'Company');
            $this->fail('It needs the owner role.');
        } catch (ModelNotFoundException) {
        }

        $this->assertSame(0, DB::table('organizations')->count());
        $this->assertSame(0, DB::table('organization_billing')->count());
    }
}
