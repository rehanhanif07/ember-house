<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Codes like WELCOME5 that only work on a customer's first order. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('promo_codes', function (Blueprint $table) {
            $table->boolean('first_order_only')->default(false)->after('max_uses_per_customer');
        });
    }

    public function down(): void
    {
        Schema::table('promo_codes', fn (Blueprint $table) => $table->dropColumn('first_order_only'));
    }
};
