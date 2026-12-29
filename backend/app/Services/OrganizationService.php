<?php

namespace App\Services;

use App\Models\Organization;
use App\Models\Role;
use App\Models\User;
use App\Services\Billing\BillingAccounts;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class OrganizationService
{
    public function createForUser(
        User $user,
        string $name
    ): Organization {
        return DB::transaction(function () use ($user, $name) {

            // Two at the same time would both get the free trial.
            User::query()->whereKey($user->id)->lockForUpdate()->first();

            $organization = Organization::create([
                'name' => $name,
                'slug' => $this->generateSlug($name),
                'owner_id' => $user->id,
                'status' => 'active',
            ]);

            // Starts the free trial, if it is the user's first one.
            app(BillingAccounts::class)
                ->initialize((string) $organization->id);

            $ownerRole = Role::where('slug', 'owner')->firstOrFail();

            $organization->memberships()->create([
                'user_id' => $user->id,
                'role_id' => $ownerRole->id,
                'status' => 'active',
                'joined_at' => now(),
            ]);

            $user->forceFill([
                'current_organization_id' => $organization->id,
            ])->save();

            return $organization;
        });
    }

    private function generateSlug(string $name): string
    {
        // The column holds 255 characters, with the ending.
        $baseSlug = Str::substr(Str::slug($name), 0, 240);

        do {
            $slug = $baseSlug.'-'.Str::lower(Str::random(6));
        } while (Organization::where('slug', $slug)->exists());

        return $slug;
    }
}
