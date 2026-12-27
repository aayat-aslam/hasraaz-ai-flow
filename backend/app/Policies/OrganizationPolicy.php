<?php

namespace App\Policies;

use App\Models\User;
use App\Models\Organization;

class OrganizationPolicy
{
    public function view(
        User $user,
        Organization $organization
    ): bool {
        return $user->memberships()
            ->where('organization_id', $organization->id)
            ->where('status', 'active')
            ->exists();
    }

    public function update(
        User $user,
        Organization $organization
    ): bool {
        return $user->hasPermission(
            'organization.update',
            $organization->id
        );
    }

    public function delete(
        User $user,
        Organization $organization
    ): bool {
        return $user->hasPermission(
            'organization.delete',
            $organization->id
        );
    }
}
