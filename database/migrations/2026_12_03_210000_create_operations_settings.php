<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Hours, slots, delivery and fees set in the admin. Empty until the first save: config/ember.php has the starting values. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('operations_settings', function (Blueprint $table) {
            $table->id();
            $table->json('data');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('operations_settings');
    }
};
