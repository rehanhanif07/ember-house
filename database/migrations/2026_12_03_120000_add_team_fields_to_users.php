<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Riders never sign in, so they don't need an email address.
            $table->string('email')->nullable()->change();
            // Set while an invitation is waiting to be accepted.
            $table->timestamp('invited_at')->nullable();
            $table->string('vehicle', 20)->nullable();
            $table->boolean('rider_paused')->default(false);
        });
    }

    public function down(): void
    {
        // The email column stays nullable: riders without one may exist by now.
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['invited_at', 'vehicle', 'rider_paused']);
        });
    }
};
