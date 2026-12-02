<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database: team roles and the Ember House menu.
     * No user accounts are created here; use `php artisan make:filament-user`
     * and `php artisan ember:assign-role <email> owner`.
     */
    public function run(): void
    {
        $this->call([
            RolesAndPermissionsSeeder::class,
            MenuSeeder::class,
            PromoCodeSeeder::class,
        ]);
    }
}
