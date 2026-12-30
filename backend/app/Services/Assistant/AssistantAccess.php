<?php

namespace App\Services\Assistant;

use App\Models\User;

final class AssistantAccess
{
    public function canView(
        User $user,
        string $organizationId
    ): bool {
        return $user->hasPermission(
            'workflows.view',
            $organizationId
        );
    }

    public function canRequest(
        User $user,
        string $organizationId,
        string $mode
    ): bool {
        if (
            ! $this->canView(
                $user,
                $organizationId
            )
            || ! $user->hasPermission(
                'workflows.execute',
                $organizationId
            )
        ) {
            return false;
        }

        if ($mode === 'review') {
            return true;
        }

        return in_array(
            $mode,
            ['generate', 'optimize'],
            true
        ) && $user->hasPermission(
            'workflows.create',
            $organizationId
        );
    }

    public function canManagePrompts(
        User $user,
        string $organizationId
    ): bool {
        return $this->canView(
            $user,
            $organizationId
        ) && $user->hasPermission(
            'workflows.update',
            $organizationId
        );
    }
}
