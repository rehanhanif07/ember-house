<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Messages from the contact page, and broken links reported from the not-found page. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contact_messages', function (Blueprint $table) {
            $table->id();
            // Only when they were signed in, so deleting an account deletes its messages.
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('topic', 20);
            $table->string('name', 120);
            $table->string('email', 190)->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('order_number', 20)->nullable();
            $table->text('message');
            $table->timestamp('handled_at')->nullable()->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('contact_messages');
    }
};
