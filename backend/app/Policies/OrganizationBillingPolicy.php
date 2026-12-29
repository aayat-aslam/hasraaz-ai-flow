<?php

namespace App\Policies;

use App\Models\Organization;
use App\Models\User;

final class OrganizationBillingPolicy
{
    public function view(
        User $user,
        Organization $organization
    ): bool {
        return $user->hasPermission(
            'billing.view',
            $organization->id
        );
    }

    public function manage(
        User $user,
        Organization $organization
    ): bool {
        return $user->hasPermission(
            'billing.view',
            $organization->id
        ) && $user->hasPermission(
            'billing.manage',
            $organization->id
        );
    }
}
