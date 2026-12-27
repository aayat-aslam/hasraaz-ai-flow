<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\Permission;
use Illuminate\Database\Seeder;

class RolePermissionSeeder extends Seeder
{
    public function run(): void
    {
        $permissions = [
            'organization.view' => 'View organization',
            'organization.update' => 'Update organization',
            'organization.delete' => 'Delete organization',

            'members.view' => 'View members',
            'members.invite' => 'Invite members',
            'members.manage' => 'Manage members',
            'members.remove' => 'Remove members',

            'workflows.view' => 'View workflows',
            'workflows.create' => 'Create workflows',
            'workflows.update' => 'Update workflows',
            'workflows.delete' => 'Delete workflows',
            'workflows.publish' => 'Publish workflows',
            'workflows.execute' => 'Execute workflows',

            'integrations.view' => 'View integrations',
            'integrations.manage' => 'Manage integrations',

            'billing.view' => 'View billing',
            'billing.manage' => 'Manage billing',
        ];

        $permissionModels = [];

        foreach ($permissions as $slug => $name) {
            $permissionModels[$slug] = Permission::updateOrCreate(
                ['slug' => $slug],
                [
                    'name' => $name,
                    'module' => explode('.', $slug)[0],
                ]
            );
        }

        $allPermissions = array_keys($permissions);

        $adminPermissions = array_filter(
            $allPermissions,
            fn ($slug) => !in_array($slug, [
                'organization.delete',
                'billing.manage',
            ])
        );

        $memberPermissions = [
            'organization.view',
            'members.view',
            'workflows.view',
            'workflows.create',
            'workflows.update',
            'workflows.execute',
            'integrations.view',
        ];

        $viewerPermissions = [
            'organization.view',
            'members.view',
            'workflows.view',
            'integrations.view',
            'billing.view',
        ];

        $roleDefinitions = [
            'owner' => [
                'name' => 'Owner',
                'permissions' => $allPermissions,
            ],
            'admin' => [
                'name' => 'Admin',
                'permissions' => array_values($adminPermissions),
            ],
            'member' => [
                'name' => 'Member',
                'permissions' => $memberPermissions,
            ],
            'viewer' => [
                'name' => 'Viewer',
                'permissions' => $viewerPermissions,
            ],
        ];

        foreach ($roleDefinitions as $slug => $definition) {
            $role = Role::updateOrCreate(
                ['slug' => $slug],
                [
                    'name' => $definition['name'],
                    'description' => $definition['name'] . ' role',
                    'is_system' => true,
                ]
            );

            $permissionIds = collect($definition['permissions'])
                ->map(fn ($permission) => $permissionModels[$permission]->id)
                ->all();

            $role->permissions()->sync($permissionIds);
        }
    }
}
