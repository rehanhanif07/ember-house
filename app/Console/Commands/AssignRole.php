<?php

namespace App\Console\Commands;

use App\Enums\StaffRole;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Console\Command;
use Spatie\Permission\Models\Role;

/**
 * Give a user a team role, replacing any role they had.
 *
 *   php artisan ember:assign-role owner@example.com owner
 *   php artisan ember:assign-role cook@example.com kitchen
 */
class AssignRole extends Command
{
    protected $signature = 'ember:assign-role {email : The user\'s email address} {role : owner, manager, staff, kitchen or rider}';

    protected $description = 'Give a user a team role (Owner, Manager, Staff, Kitchen or Rider)';

    public function handle(): int
    {
        $role = StaffRole::tryFrom(strtolower((string) $this->argument('role')));

        if ($role === null) {
            $this->error('Unknown role. Use one of: '.implode(', ', StaffRole::values()).'.');

            return self::FAILURE;
        }

        $user = User::query()->where('email', $this->argument('email'))->first();

        if ($user === null) {
            $this->error('No user with that email address.');

            return self::FAILURE;
        }

        if (! Role::query()->where('name', $role->value)->exists()) {
            $this->call('db:seed', ['--class' => RolesAndPermissionsSeeder::class, '--no-interaction' => true]);
        }

        if ($role !== StaffRole::Owner && $user->hasRole(StaffRole::Owner->value) && User::role(StaffRole::Owner->value)->count() === 1) {
            $this->error("{$user->name} is the only owner. Make someone else an owner first.");

            return self::FAILURE;
        }

        $user->syncRoles([$role->value]);

        $this->info("{$user->name} is now {$role->label()}.");

        return self::SUCCESS;
    }
}
