<?php

namespace Database\Seeders;

use App\Domain\Identity\Models\Permission;
use App\Domain\Identity\Models\Role;
use Illuminate\Database\Seeder;

class RolesAndPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        $permissions = [
            ['name' => 'View Dashboard', 'slug' => 'dashboard.view', 'module' => 'dashboard'],
            ['name' => 'View Users', 'slug' => 'users.view', 'module' => 'identity'],
            ['name' => 'Manage Users', 'slug' => 'users.manage', 'module' => 'identity'],
            ['name' => 'View Agents', 'slug' => 'agents.view', 'module' => 'agents'],
            ['name' => 'Approve Agents', 'slug' => 'agents.approve', 'module' => 'agents'],
            ['name' => 'Suspend Agents', 'slug' => 'agents.suspend', 'module' => 'agents'],
            ['name' => 'View Devices', 'slug' => 'devices.view', 'module' => 'devices'],
            ['name' => 'Manage Devices', 'slug' => 'devices.manage', 'module' => 'devices'],
            ['name' => 'View Finance', 'slug' => 'finance.view', 'module' => 'finance'],
            ['name' => 'Manage Settlements', 'slug' => 'settlements.manage', 'module' => 'finance'],
            ['name' => 'Manage Settings', 'slug' => 'settings.manage', 'module' => 'settings'],
            ['name' => 'View Audit Logs', 'slug' => 'audit.view', 'module' => 'audit'],
        ];

        $permissionIds = [];
        foreach ($permissions as $item) {
            $permission = Permission::updateOrCreate(['slug' => $item['slug']], $item);
            $permissionIds[$item['slug']] = $permission->id;
        }

        $superAdmin = Role::updateOrCreate(
            ['slug' => 'super-admin'],
            ['name' => 'Super Administrator', 'description' => 'Full platform access']
        );
        $superAdmin->permissions()->sync(array_values($permissionIds));

        $opsAdmin = Role::updateOrCreate(
            ['slug' => 'operations-admin'],
            ['name' => 'Operations Administrator', 'description' => 'Agents, stations, and devices management']
        );
        $opsAdmin->permissions()->sync([
            $permissionIds['dashboard.view'],
            $permissionIds['agents.view'],
            $permissionIds['agents.approve'],
            $permissionIds['agents.suspend'],
            $permissionIds['devices.view'],
            $permissionIds['devices.manage'],
        ]);

        Role::updateOrCreate(
            ['slug' => 'agent'],
            ['name' => 'Local Charging Agent', 'description' => 'Operates Agent Boxes and battery swaps']
        );

        Role::updateOrCreate(
            ['slug' => 'customer'],
            ['name' => 'EV Customer', 'description' => 'Uses charging and battery swap services']
        );
    }
}
