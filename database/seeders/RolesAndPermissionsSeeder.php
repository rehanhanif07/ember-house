<?php

namespace Database\Seeders;

use App\Enums\Ability;
use App\Enums\StaffRole;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Creates the five team roles and their permissions. Safe to run again: defaults are
 * only given to roles and permissions that didn't exist yet, so changes made in
 * Admin → Roles & permissions are kept. Owner always gets everything.
 */
class RolesAndPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $newAbilities = [];

        foreach (Ability::cases() as $ability) {
            if (Permission::findOrCreate($ability->value, 'web')->wasRecentlyCreated) {
                $newAbilities[] = $ability;
            }
        }

        foreach (StaffRole::cases() as $staffRole) {
            $role = Role::findOrCreate($staffRole->value, 'web');
            $candidates = $role->wasRecentlyCreated || $staffRole === StaffRole::Owner ? Ability::cases() : $newAbilities;
            $defaults = array_filter($candidates, fn (Ability $ability) => in_array($staffRole, $ability->defaultRoles(), true));

            $role->givePermissionTo(array_values(array_map(fn (Ability $ability) => $ability->value, $defaults)));
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
