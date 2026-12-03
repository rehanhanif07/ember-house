<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Ember Club: one row of settings, the rewards, birthdays, and the reward used on an order. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('loyalty_settings', function (Blueprint $table) {
            $table->id();
            $table->boolean('is_on')->default(true);
            $table->decimal('points_per_dollar', 4, 2)->default(1);
            $table->unsignedInteger('welcome_points')->default(50);
            $table->boolean('food_only')->default(true);
            $table->unsignedSmallInteger('expiry_months')->default(12);
            $table->boolean('birthday_on')->default(true);
            $table->string('birthday_treat', 20)->default('dessert');
            $table->timestamps();
        });

        Schema::create('rewards', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('points');
            $table->string('name', 60);
            $table->decimal('value', 8, 2);
            $table->timestamps();
        });

        DB::table('loyalty_settings')->insert(['created_at' => now(), 'updated_at' => now()]);
        DB::table('rewards')->insert(array_map(fn (array $r) => [...$r, 'created_at' => now(), 'updated_at' => now()], [
            ['points' => 300, 'name' => 'Free dessert', 'value' => 8.99],
            ['points' => 500, 'name' => 'Free main, up to $25', 'value' => 25],
            ['points' => 1000, 'name' => '$40 off your order', 'value' => 40],
        ]));

        Schema::table('points_entries', function (Blueprint $table) {
            // earn, redeem, return, welcome or expire; empty when someone on the team did it.
            $table->string('kind', 20)->nullable();
            // An order can't earn or be charged twice.
            $table->unique(['order_id', 'kind']);
        });

        Schema::table('orders', function (Blueprint $table) {
            // A reward's id, or "birthday".
            $table->string('reward_key', 20)->nullable();
            $table->string('reward_name', 60)->nullable();
            $table->unsignedInteger('reward_points')->default(0);
            $table->decimal('reward_value', 8, 2)->default(0);
        });

        Schema::table('users', function (Blueprint $table) {
            // Month and day only, like 03-05.
            $table->string('birthday', 5)->nullable()->index();
            $table->timestamp('birthday_saved_at')->nullable();
            $table->timestamp('points_notice_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['birthday', 'birthday_saved_at', 'points_notice_at']));
        Schema::table('orders', fn (Blueprint $table) => $table->dropColumn(['reward_key', 'reward_name', 'reward_points', 'reward_value']));
        Schema::table('points_entries', function (Blueprint $table) {
            $table->dropUnique(['order_id', 'kind']);
            $table->dropColumn('kind');
        });
        Schema::dropIfExists('rewards');
        Schema::dropIfExists('loyalty_settings');
    }
};
