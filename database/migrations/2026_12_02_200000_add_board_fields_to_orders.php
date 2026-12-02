<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            // Prep time the team promised when accepting the order.
            $table->unsignedSmallInteger('prep_minutes')->nullable()->after('placed_at');
            $table->foreignId('rider_id')->nullable()->after('user_id')->constrained('users')->nullOnDelete();
            $table->string('rejection_reason', 120)->nullable()->after('cancelled_at');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('rider_id');
            $table->dropColumn(['prep_minutes', 'rejection_reason']);
        });
    }
};
