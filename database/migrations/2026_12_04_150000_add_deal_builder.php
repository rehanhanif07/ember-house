<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A deal is a dish made of other dishes. "Any drink" items get option groups the builder keeps up to date. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('dishes', function (Blueprint $table) {
            // Filled in by the deals builder: "fixed" or "percent".
            $table->string('deal_pricing', 10)->nullable();
            $table->unsignedTinyInteger('deal_percent')->nullable();
            $table->boolean('show_on_home')->default(true);
            $table->boolean('show_on_menu')->default(true);
        });

        Schema::create('deal_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('deal_id')->constrained('dishes')->cascadeOnDelete();
            // One of these: a set dish, or the customer's choice from a category.
            $table->foreignId('dish_id')->nullable()->constrained('dishes')->cascadeOnDelete();
            $table->foreignId('category_id')->nullable()->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('quantity')->default(1);
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
        });

        Schema::table('option_groups', function (Blueprint $table) {
            // Made by the builder. "Any drink × 4" is four groups, picks 1 to 4.
            $table->foreignId('deal_item_id')->nullable()->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('deal_pick')->nullable();
        });

        Schema::table('option_choices', function (Blueprint $table) {
            $table->foreignId('dish_id')->nullable()->constrained()->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('option_choices', fn (Blueprint $table) => $table->dropConstrainedForeignId('dish_id'));
        Schema::table('option_groups', function (Blueprint $table) {
            $table->dropConstrainedForeignId('deal_item_id');
            $table->dropColumn('deal_pick');
        });
        Schema::dropIfExists('deal_items');
        Schema::table('dishes', fn (Blueprint $table) => $table->dropColumn(['deal_pricing', 'deal_percent', 'show_on_home', 'show_on_menu']));
    }
};
