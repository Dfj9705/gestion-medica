<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class AccessSeeder extends Seeder
{
    public function run(): void
    {
        foreach (array_keys(config('access.permissions')) as $permission) {
            Permission::findOrCreate($permission, 'web');
        }
        foreach (array_keys(config('access.roles')) as $name) {
            $role = Role::findOrCreate($name, 'web');
            if ($name === 'branch-admin' && $role->wasRecentlyCreated) {
                $role->givePermissionTo(['branch.edit', 'staff.manage']);
            }
        }
    }
}
