<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Booking rules set in the admin. Empty until the first save: config/ember.php has the starting values. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reservation_settings', function (Blueprint $table) {
            $table->id();
            $table->json('data');
            $table->timestamps();
        });

        // For private dining and catering enquiries from the contact page.
        Schema::table('contact_messages', function (Blueprint $table) {
            $table->date('event_date')->nullable();
            $table->unsignedSmallInteger('guests')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('contact_messages', fn (Blueprint $table) => $table->dropColumn(['event_date', 'guests']));
        Schema::dropIfExists('reservation_settings');
    }
};
