<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One row: whether the site takes orders, and how much longer food takes right now.
        Schema::create('online_ordering', function (Blueprint $table) {
            $table->id();
            $table->string('status', 20)->default('open');
            $table->unsignedSmallInteger('extra_minutes')->default(0);
            $table->timestamps();
        });

        // Only windows the team changed; everything else uses the limit in config/ember.php.
        Schema::create('order_windows', function (Blueprint $table) {
            $table->id();
            $table->date('date');
            $table->unsignedSmallInteger('minutes');
            $table->unsignedSmallInteger('order_limit')->nullable();
            $table->boolean('is_paused')->default(false);
            $table->timestamps();
            $table->unique(['date', 'minutes']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->boolean('on_shift')->default(false);
        });

        Schema::table('orders', function (Blueprint $table) {
            // Extra time quoted when the order was placed, so its arrival estimate doesn't move later.
            $table->unsignedSmallInteger('extra_minutes')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('orders', fn (Blueprint $table) => $table->dropColumn('extra_minutes'));
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('on_shift'));
        Schema::dropIfExists('order_windows');
        Schema::dropIfExists('online_ordering');
    }
};
