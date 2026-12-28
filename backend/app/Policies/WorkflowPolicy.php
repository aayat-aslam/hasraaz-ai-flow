<?php

namespace App\Policies;

use App\Models\User;
use App\Models\Workflow;

class WorkflowPolicy
{
    private function allowed(
        User $user,
        string $permission,
        ?Workflow $workflow = null
    ): bool {
        $attributes = request()->attributes;

        $organization = $attributes->get('organization');
        $membership = $attributes->get('organization_membership');

        if (
            ! $organization ||
            ! $membership ||
            $membership->user_id !== $user->id
        ) {
            return false;
        }

        if (
            $workflow &&
            $workflow->organization_id !== $organization->id
        ) {
            return false;
        }

        // The membership keeps its role and permissions once loaded, so
        // checking a whole list of workflows needs no extra queries.
        return $membership->role?->permissions
            ->contains('slug', $permission) ?? false;
    }

    public function viewAny(User $user): bool
    {
        return $this->allowed(
            $user,
            'workflows.view'
        );
    }

    public function view(
        User $user,
        Workflow $workflow
    ): bool {
        return $this->allowed(
            $user,
            'workflows.view',
            $workflow
        );
    }

    public function create(User $user): bool
    {
        return $this->allowed(
            $user,
            'workflows.create'
        );
    }

    public function update(
        User $user,
        Workflow $workflow
    ): bool {
        return $this->allowed(
            $user,
            'workflows.update',
            $workflow
        );
    }

    public function publish(
        User $user,
        Workflow $workflow
    ): bool {
        return $this->allowed(
            $user,
            'workflows.publish',
            $workflow
        );
    }

    public function delete(
        User $user,
        Workflow $workflow
    ): bool {
        return $this->allowed(
            $user,
            'workflows.delete',
            $workflow
        );
    }

    public function viewVersions(
        User $user,
        Workflow $workflow
    ): bool {
        return $this->view($user, $workflow);
    }

    public function execute(
        User $user,
        Workflow $workflow
    ): bool {
        return $this->allowed(
            $user,
            'workflows.execute',
            $workflow
        );
    }
}
