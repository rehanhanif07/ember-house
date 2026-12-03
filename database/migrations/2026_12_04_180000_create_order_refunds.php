<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_refunds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->restrictOnDelete();
            $table->foreignId('refunded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->decimal('amount', 10, 2);
            // The part that was food, before tax: what loyalty points were earned on.
            $table->decimal('food_amount', 10, 2)->default(0);
            $table->json('lines');
            $table->string('reason', 120);
            $table->string('method', 10); // card or cash
            // pending until Stripe confirms, so a lost reply can't lead to paying twice
            $table->string('status', 10)->index();
            $table->string('stripe_refund_id', 100)->nullable()->unique();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_refunds');
    }
};
