<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            // When each step of the order happened, for the tracking timeline.
            $table->timestamp('preparing_at')->nullable()->after('placed_at');
            $table->timestamp('ready_at')->nullable()->after('preparing_at');
            $table->timestamp('out_for_delivery_at')->nullable()->after('ready_at');
            $table->timestamp('completed_at')->nullable()->after('out_for_delivery_at');
            $table->timestamp('cancelled_at')->nullable()->after('completed_at');
            // The customer's 1–5 star rating after the meal.
            $table->unsignedTinyInteger('rating')->nullable()->after('cancelled_at');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn(['preparing_at', 'ready_at', 'out_for_delivery_at', 'completed_at', 'cancelled_at', 'rating']);
        });
    }
};
