<?php

namespace Database\Seeders;

use App\Enums\Ability;
use App\Enums\StaffRole;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Creates the five team roles and their permissions. Safe to run again:
 * it brings existing roles back in line with the defaults in App\Enums\Ability.
 */
class RolesAndPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (Ability::cases() as $ability) {
            Permission::findOrCreate($ability->value, 'web');
        }

        foreach (StaffRole::cases() as $staffRole) {
            $role = Role::findOrCreate($staffRole->value, 'web');

            $abilities = array_filter(
                Ability::cases(),
                fn (Ability $ability) => in_array($staffRole, $ability->defaultRoles(), true),
            );

            $role->syncPermissions(array_map(fn (Ability $ability) => $ability->value, $abilities));
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
