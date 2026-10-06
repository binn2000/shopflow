<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use App\Support\Authorization\PermissionCatalog;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Idempotent: safe to run on every deploy. Syncs roles/permissions with PermissionCatalog.
 */
class RolesAndPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function () {
            $permissionIds = [];
            foreach (PermissionCatalog::PERMISSIONS as $name => $label) {
                $permissionIds[$name] = Permission::updateOrCreate(['name' => $name], ['label' => $label])->id;
            }

            foreach (PermissionCatalog::ROLES as $name => $label) {
                $role = Role::updateOrCreate(['name' => $name], ['label' => $label]);
                $names = PermissionCatalog::matrix()[$name] ?? [];
                $role->permissions()->sync(array_map(fn (string $p) => $permissionIds[$p], $names));
            }
        });
    }
}
