<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;

class RolePermissionSeeder extends Seeder
{
    public function run(): void
    {
        $permissions = [
            'organizations' => ['view', 'create', 'update', 'delete'],
            'agents' => ['view', 'manage'],
            'packages' => ['view', 'manage'],
            'payments' => ['view'],
            'finance' => ['view', 'export'],
            'campaigns' => ['view', 'manage'],
            'settings' => ['manage'],
        ];

        foreach ($permissions as $group => $actions) {
            foreach ($actions as $action) {
                Permission::firstOrCreate(
                    ['name' => "{$group}.{$action}"],
                    ['group' => $group]
                );
            }
        }

        $all = Permission::pluck('id', 'name')->all();
        $give = function (string $roleName, array $names) use ($all) {
            $role = Role::firstOrCreate(['name' => $roleName]);
            $role->permissions()->sync(array_values(array_intersect_key($all, array_flip($names))));
        };

        // Super Admin: everything.
        $give('Super Admin', array_keys($all));

        // Finance: packages + payments + finance, orgs read-only.
        $give('Finance', [
            'organizations.view', 'packages.view', 'packages.manage',
            'payments.view', 'finance.view', 'finance.export',
        ]);

        // Support: orgs/agents/campaigns view + edit. No finance, no payments, no delete.
        $give('Support', [
            'organizations.view', 'organizations.create', 'organizations.update',
            'agents.view', 'agents.manage',
            'campaigns.view', 'campaigns.manage',
        ]);
    }
}
