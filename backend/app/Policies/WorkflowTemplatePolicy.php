<?php

namespace App\Policies;

use App\Models\Organization;
use App\Models\User;
use App\Models\WorkflowTemplate;

final class WorkflowTemplatePolicy
{
    public function browse(
        User $user,
        Organization $organization
    ): bool {
        return $user->hasPermission(
            'workflows.view',
            $organization->id
        );
    }

    public function create(
        User $user,
        Organization $organization
    ): bool {
        return $user->hasPermission(
            'workflows.create',
            $organization->id
        ) && $user->hasPermission(
            'workflows.update',
            $organization->id
        );
    }

    public function update(
        User $user,
        WorkflowTemplate $template,
        Organization $organization
    ): bool {
        return $template->organization_id
            === $organization->id
            && ! $template->archived_at
            && $user->hasPermission(
                'workflows.update',
                $organization->id
            );
    }

    public function share(
        User $user,
        WorkflowTemplate $template,
        Organization $organization
    ): bool {
        return $template->organization_id
            === $organization->id
            && ! $template->archived_at
            && $user->hasPermission(
                'workflows.delete',
                $organization->id
            );
    }

    public function archive(
        User $user,
        WorkflowTemplate $template,
        Organization $organization
    ): bool {
        return $this->share(
            $user,
            $template,
            $organization
        );
    }
}
