<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** What the Customers page keeps: allergies, team notes, blocks, deletion requests and points. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('allergy_note', 200)->nullable();
            $table->text('staff_note')->nullable();
            $table->timestamp('blocked_at')->nullable();
            $table->timestamp('deletion_requested_at')->nullable();
            $table->timestamp('erased_at')->nullable();
        });

        // The balance is the sum, so every change keeps its reason.
        Schema::create('points_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('added_by')->nullable()->constrained('users')->nullOnDelete();
            $table->integer('points');
            $table->string('reason', 120);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('points_entries');
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['allergy_note', 'staff_note', 'blocked_at', 'deletion_requested_at', 'erased_at']);
        });
    }
};
