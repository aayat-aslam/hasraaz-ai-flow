<?php

namespace App\Policies;

use App\Models\Organization;
use App\Models\User;

class OrganizationBillingPolicy
{
    public function view(
        User $user,
        Organization $organization
    ): bool {
        return $user->hasPermission(
            'billing.view',
            (string) $organization->id
        );
    }

    public function manage(
        User $user,
        Organization $organization
    ): bool {
        return $user->hasPermission(
            'billing.manage',
            (string) $organization->id
        );
    }
}
