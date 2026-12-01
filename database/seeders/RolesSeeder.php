<?php
namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Role;
use Spatie\Permission\Models\Permission;

class RolesSeeder extends Seeder
{
    public function run(): void
    {
        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();

        $permissions = [
            'create-post','edit-post','delete-post','pin-post',
            'create-page','manage-page','delete-page',
            'create-group','manage-group','delete-group',
            'view-reports','resolve-reports',
            'ban-users','warn-users','verify-users','impersonate-users',
            'access-admin','manage-users','manage-ads','manage-settings',
            'create-ads','approve-ads','reject-ads',
        ];

        foreach ($permissions as $perm) {
            Permission::firstOrCreate(['name' => $perm, 'guard_name' => 'web']);
        }

        $roles = [
            'user'        => ['create-post','create-page','create-group','create-ads'],
            'moderator'   => ['view-reports','resolve-reports','ban-users','warn-users','access-admin','create-post'],
            'admin'       => array_diff($permissions, ['impersonate-users']),
            'super-admin' => $permissions,
        ];

        foreach ($roles as $roleName => $rolePerms) {
            $role = Role::firstOrCreate(['name' => $roleName, 'guard_name' => 'web']);
            $role->syncPermissions($rolePerms);
        }

        $this->command->info('✅ Roles & permissions créés');
    }
}
