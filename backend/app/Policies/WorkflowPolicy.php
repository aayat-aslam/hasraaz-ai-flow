<?php

namespace App\Policies;

use App\Models\Organization;
use App\Models\User;
use App\Models\Workflow;

class WorkflowPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->allows($user, 'workflows.view');
    }

    public function view(User $user, Workflow $workflow): bool
    {
        return $this->allows($user, 'workflows.view', $workflow);
    }

    public function viewVersions(User $user, Workflow $workflow): bool
    {
        return $this->allows($user, 'workflows.view', $workflow);
    }

    public function create(User $user): bool
    {
        return $this->allows($user, 'workflows.create');
    }

    public function update(User $user, Workflow $workflow): bool
    {
        return $this->allows($user, 'workflows.update', $workflow);
    }

    public function publish(User $user, Workflow $workflow): bool
    {
        return $this->allows($user, 'workflows.publish', $workflow);
    }

    public function delete(User $user, Workflow $workflow): bool
    {
        return $this->allows($user, 'workflows.delete', $workflow);
    }

    /**
     * Check a permission in the active organization, which the
     * "organization" middleware sets. A workflow must belong to it.
     */
    private function allows(
        User $user,
        string $permission,
        ?Workflow $workflow = null
    ): bool {
        $organization = request()->attributes->get('organization');

        if (!$organization instanceof Organization) {
            return false;
        }

        if ($workflow && $workflow->organization_id !== $organization->id) {
            return false;
        }

        return $user->hasPermission($permission, $organization->id);
    }
}
