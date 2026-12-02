<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reservations', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 20)->unique()->nullable();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->unsignedTinyInteger('party_size');
            $table->timestamp('starts_at')->index();
            $table->string('status', 20)->index();
            $table->string('seating', 20);
            $table->string('occasion', 20)->nullable();
            $table->boolean('high_chair')->default(false);
            $table->boolean('accessible')->default(false);
            $table->string('notes', 300)->nullable();
            $table->string('contact_name', 120);
            $table->string('contact_phone', 30);
            $table->string('contact_email', 190);
            // Card hold for bigger groups: saved with Stripe, charged only for a no-show.
            $table->string('card_hold', 20)->default('none');
            $table->string('stripe_setup_intent', 100)->nullable()->unique();
            $table->string('stripe_payment_method', 100)->nullable();
            $table->string('card_label', 60)->nullable();
            $table->decimal('no_show_fee', 8, 2)->default(0);
            $table->timestamp('no_show_charged_at')->nullable();
            $table->string('no_show_charge_id', 100)->nullable();
            $table->timestamp('seated_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reservations');
    }
};
