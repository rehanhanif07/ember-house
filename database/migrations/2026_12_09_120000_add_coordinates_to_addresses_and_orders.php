<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Where an address is on the map, found once at checkout. A saved address isn't looked up
 * again, and an order keeps its spot for the rider's map.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['addresses', 'orders'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->decimal('latitude', 10, 7)->nullable();
                $table->decimal('longitude', 10, 7)->nullable();
            });
        }
    }

    public function down(): void
    {
        foreach (['addresses', 'orders'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropColumn(['latitude', 'longitude']));
        }
    }
};
